<?php

use App\Modules\Beneficiaries\Models\Household;
use App\Modules\Core\Models\AuditLog;
use App\Modules\DataQuality\Actions\ApplyRetention;
use App\Modules\Distributions\Models\DistributionRecipient;
use App\Modules\Feedback\Models\FeedbackCase;
use App\Modules\Messaging\Models\SmsMessage;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\AidTracker\AidTestHelpers;

uses(AidTestHelpers::class);

beforeEach(function () {
    $this->setUpOrganisation();
    $this->project = $this->activeProject($this->co);
    $this->pm = $this->makeUser('project_manager', $this->co);
    $this->household = $this->makeHousehold($this->foA, ['phone' => '0599111222', 'national_id' => '411111111', 'head_birth_year' => 1987, 'address' => 'Fictional street 1']);
    $this->makeEligible($this->project, $this->household);
});

it('erases personal data when consent is withdrawn and keeps what was delivered', function () {
    Sanctum::actingAs($this->pm, ['distributions:read', 'distributions:write']);
    $made = fn ($date) => $this->postJson('/api/v1/distributions', ['project_id' => $this->project->ulid, 'title' => 'R', 'modality' => 'food_parcel',
        'planned_date' => $date, 'location' => 'Point', 'items_per_household' => 1])->json('data.id');
    $past = $made(now()->toDateString());
    $this->postJson("/api/v1/distributions/{$past}/generate-list");
    DistributionRecipient::query()->update(['status' => 'received', 'received_at' => now(), 'proxy_name' => 'Fictional Proxy']);
    $next = $made(now()->addDays(5)->toDateString());
    $this->postJson("/api/v1/distributions/{$next}/generate-list");
    $this->pm = $this->pm->fresh();
    $this->actingAs($this->pm)->post("/distributions/{$next}/sms", ['template' => 'notice']);

    $url = "/households/{$this->household->ulid}/anonymise";
    $this->actingAs($this->makeUser('field_officer', $this->foA))->post($url, ['confirm_reference' => $this->household->reference, 'channel' => 'phone'])->assertForbidden();
    $this->actingAs($this->pm)->post($url, ['confirm_reference' => 'HH-WRONG', 'channel' => 'phone'])->assertSessionHasErrors('confirm_reference');
    $this->post($url, ['confirm_reference' => $this->household->reference, 'channel' => 'phone'])->assertSessionHas('success');

    $h = $this->household->fresh();
    expect($h->head_name)->toBe('—')->and($h->phone)->toBeNull()->and($h->national_id)->toBeNull()->and($h->phone_index)->toBeNull()
        ->and($h->address)->toBeNull()->and($h->head_birth_year)->toBe(1980)->and($h->status)->toBe('anonymised')
        ->and($h->size)->toBe(5);                                                     // statistics kept
    expect(DistributionRecipient::where('household_id', $h->id)->toBase()->pluck('status')->all())->toBe(['received'])   // taken off the next list
        ->and(DistributionRecipient::where('household_id', $h->id)->value('proxy_name'))->toBeNull()
        ->and(SmsMessage::where('household_id', $h->id)->toBase()->get()->every(fn ($m) => $m->phone === '' && $m->body === ''))->toBeTrue()
        ->and(AuditLog::where('action', 'household.anonymised')->sole()->properties)->toBe(['reason' => 'consent_withdrawn', 'channel' => 'phone']);

    // No longer searchable, editable or revealable; cannot be erased twice.
    expect($this->postJson('/lookup', ['q' => '0599111222'])->json('results'))->toBe([]);
    $this->get("/households/{$h->ulid}/edit")->assertForbidden();
    $this->post($url, ['confirm_reference' => $h->reference, 'channel' => 'phone'])->assertSessionHas('error', __('errors.already_anonymised'));
});

it('erases households and complainant contacts once the retention period is over', function () {
    config(['aid.retention_months' => 24]);
    $old = $this->activeProject($this->co, ['start_date' => now()->subMonths(40), 'end_date' => now()->addMonth()]);
    $oldHousehold = $this->makeHousehold($this->foA);
    $this->makeEligible($old, $oldHousehold);
    $this->makeEligible($old, $this->household);              // still in an active project: kept
    $old->update(['status' => 'closed', 'end_date' => now()->subMonths(26)]);
    Household::query()->update(['created_at' => now()->subMonths(30)]);
    $case = FeedbackCase::create(['reference' => 'CFM-1', 'office_id' => $this->foA->id, 'channel' => 'hotline', 'category' => 'information_request',
        'sensitivity' => 'normal', 'priority' => 'low', 'status' => 'closed', 'description' => 'Fictional', 'complainant_name' => 'Fictional Name',
        'complainant_phone' => '+970599000000', 'closed_at' => now()->subMonths(25), 'created_by' => $this->pm->id]);

    expect(ApplyRetention::dueHouseholds()->pluck('id')->all())->toBe([$oldHousehold->id]);
    $this->artisan('aid:retention --dry-run')->expectsOutputToContain('Due: 1 households, 1 complaint contacts')->assertSuccessful();
    expect($oldHousehold->fresh()->status)->toBe('active');

    $this->artisan('aid:retention')->assertSuccessful();
    expect($oldHousehold->fresh()->anonymised_reason)->toBe('retention')
        ->and($this->household->fresh()->status)->toBe('active')
        ->and($case->fresh()->complainant_name)->toBeNull()->and($case->fresh()->contact_erased_at)->not->toBeNull()
        ->and(Household::where('status', 'anonymised')->count())->toBe(1);
});
