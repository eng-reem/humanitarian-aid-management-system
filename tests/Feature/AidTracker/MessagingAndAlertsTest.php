<?php

use App\Modules\Core\Models\AuditLog;
use App\Modules\Distributions\Models\DistributionRecipient;
use App\Modules\Feedback\Actions\ManageFeedbackCase;
use App\Modules\Feedback\Actions\RegisterFeedbackCase;
use App\Modules\Messaging\Models\SmsMessage;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\AidTracker\AidTestHelpers;

uses(AidTestHelpers::class);

beforeEach(function () {
    $this->setUpOrganisation();
    $this->project = $this->activeProject($this->co);
    $this->withPhone = $this->makeHousehold($this->foA);
    $this->optedOut = $this->makeHousehold($this->foA, ['sms_opt_out' => true]);
    $this->noPhone = $this->makeHousehold($this->foA, ['phone' => null]);
    foreach ([$this->withPhone, $this->optedOut, $this->noPhone] as $h) {
        $this->makeEligible($this->project, $h);
    }
    $this->pm = $this->makeUser('project_manager', $this->co);
});

function listedDistribution($test, string $modality = 'cash'): string
{
    Sanctum::actingAs($test->pm, ['distributions:read', 'distributions:write']);
    $id = $test->postJson('/api/v1/distributions', array_merge([
        'project_id' => $test->project->ulid, 'title' => 'Round', 'modality' => $modality, 'planned_date' => now()->addDay()->toDateString(), 'location' => 'Al-Mawasi point',
    ], $modality === 'cash' ? ['cash_amount' => 750, 'codes_expire_at' => now()->addWeek()->toDateString()] : ['items_per_household' => 1]))->json('data.id');
    $test->postJson("/api/v1/distributions/{$id}/generate-list")->assertOk();

    return $id;
}

it('texts the redemption code only to households with a phone who did not opt out, once', function () {
    $id = listedDistribution($this);
    Log::spy();
    $this->actingAs($this->pm)->post("/distributions/{$id}/sms", ['template' => 'code'])->assertSessionHas('success');

    $message = SmsMessage::sole();
    $code = DistributionRecipient::where('household_id', $this->withPhone->id)->first()->redemption_code;
    expect($message->household_id)->toBe($this->withPhone->id)
        ->and($message->status)->toBe('sent')                                   // the queue runs synchronously in tests
        ->and($message->body)->toContain(DistributionRecipient::formatCode($code))->toContain('750')
        ->and(DB::table('sms_messages')->value('body'))->not->toContain(substr($code, 0, 4)); // encrypted at rest
    // The log gateway never writes the code or the full phone number.
    Log::shouldHaveReceived('info')->withArgs(fn ($msg, $ctx) => ! str_contains($ctx['body'], substr($code, 0, 4)) && str_contains($ctx['to'], '•'));

    // Sending again does not duplicate.
    $this->post("/distributions/{$id}/sms", ['template' => 'code']);
    expect(SmsMessage::count())->toBe(1);

    // The log page hides the code too.
    $page = $this->get('/messages')->assertOk()->viewData('page')['props']['messages']['data'][0];
    expect($page['body'])->toContain('••••-••••')->not->toContain(substr($code, 0, 4))->and($page['phone'])->toStartWith('•');
});

it('limits code resends and refuses codes for in-kind distributions', function () {
    $id = listedDistribution($this);
    $recipient = DistributionRecipient::where('household_id', $this->withPhone->id)->first();
    $this->actingAs($this->pm);
    foreach (range(1, 3) as $i) {
        $this->post("/distributions/{$id}/recipients/{$recipient->ulid}/sms")->assertSessionHas('success');
    }
    $this->post("/distributions/{$id}/recipients/{$recipient->ulid}/sms")->assertSessionHas('error', __('errors.sms_limit'));
    $noPhone = DistributionRecipient::where('household_id', $this->noPhone->id)->first();
    $this->post("/distributions/{$id}/recipients/{$noPhone->ulid}/sms")->assertSessionHas('error', __('errors.sms_no_phone'));
    expect(AuditLog::where('action', 'sms.code_resent')->count())->toBe(3);

    $food = listedDistribution($this, 'food_parcel');
    $this->post("/distributions/{$food}/sms", ['template' => 'code'])->assertSessionHas('error', __('errors.sms_code_cash_only'));
    $this->post("/distributions/{$food}/sms", ['template' => 'notice'])->assertSessionHas('success');
    expect(SmsMessage::where('template', 'notice')->sole()->body)->toContain('Al-Mawasi point');

    // Another field office cannot reach these households.
    $this->actingAs($this->makeUser('field_officer', $this->foB))->post("/distributions/{$id}/recipients/{$recipient->ulid}/sms")->assertNotFound();
});

it('alerts the right staff, without personal data', function () {
    $cfm = $this->makeUser('cfm_officer', $this->co);
    $psea = $this->makeUser('cfm_focal_point_restricted', $this->co);
    $officer = $this->makeUser('field_officer', $this->foA);
    $register = fn ($category) => app(RegisterFeedbackCase::class)->handle(['office_id' => $this->foA->id, 'channel' => 'hotline', 'category' => $category, 'description' => 'Fictional', 'complainant_name' => 'Hidden Name'], $officer);

    $sea = $register('sexual_exploitation_abuse');
    expect($psea->unreadNotifications()->count())->toBe(1)->and($cfm->notifications()->count())->toBe(0)
        ->and(json_encode($psea->notifications->first()->data))->toContain($sea->reference)->not->toContain('Hidden');

    $case = $register('eligibility_inquiry');
    $other = $this->makeUser('cfm_officer', $this->co);
    app(ManageFeedbackCase::class)->assign($case, $other, $cfm);
    expect($other->notifications()->first()->data['type'])->toBe('feedback_assigned');

    // Daily digest: the case is past its resolution date.
    $this->travel(30)->days();
    $this->artisan('aid:daily-alerts')->assertSuccessful();
    expect($other->notifications()->where('data->type', 'feedback_overdue')->count())->toBe(1);

    // The bell shows the unread count; opening an alert marks it read and follows its link.
    $this->actingAs($other)->get('/dashboard')->assertInertia(fn ($page) => $page->where('alerts.unread', 2));
    $id = $other->notifications()->first()->id;
    $this->get("/notifications/{$id}/open")->assertRedirect("/feedback/{$case->ulid}");
    expect($other->unreadNotifications()->count())->toBe(1);
});
