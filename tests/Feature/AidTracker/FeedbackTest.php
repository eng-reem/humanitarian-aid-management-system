<?php

use App\Modules\Core\Models\AuditLog;
use App\Modules\Feedback\Actions\ManageFeedbackCase;
use App\Modules\Feedback\Actions\RegisterFeedbackCase;
use App\Modules\Feedback\Models\FeedbackCase;
use App\Modules\Reporting\Queries\DashboardKpis;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\AidTracker\AidTestHelpers;

uses(AidTestHelpers::class);

beforeEach(function () {
    $this->setUpOrganisation();
    $this->cfm = $this->makeUser('cfm_officer', $this->co);
    $this->psea = $this->makeUser('cfm_focal_point_restricted', $this->co);
    $this->officer = $this->makeUser('field_officer', $this->foA);
});

function logCase($test, string $category, array $extra = []): FeedbackCase
{
    return app(RegisterFeedbackCase::class)->handle(array_merge([
        'office_id' => $test->officer->office_id, 'channel' => 'help_desk', 'category' => $category,
        'description' => 'Fictional case for testing', 'complainant_name' => 'Test Person', 'complainant_phone' => '0599111222',
    ], $extra), $test->officer);
}

it('hides restricted cases from everyone except the designated focal point, including admins', function () {
    $normal = logCase($this, 'assistance_not_received');
    $sea = logCase($this, 'sexual_exploitation_abuse');
    $admin = $this->makeUser('system_admin', $this->hq);

    expect($sea->sensitivity)->toBe('restricted')->and($sea->priority)->toBe('urgent')
        ->and(FeedbackCase::visibleTo($admin)->pluck('id')->all())->toBe([$normal->id])
        ->and(FeedbackCase::visibleTo($this->cfm)->pluck('id')->all())->toBe([$normal->id])
        ->and(FeedbackCase::visibleTo($this->psea)->count())->toBe(2)
        // The officer who logged it sees their normal case but not the restricted one.
        ->and(FeedbackCase::visibleTo($this->officer)->pluck('id')->all())->toBe([$normal->id]);

    $this->actingAs($admin)->get("/feedback/{$sea->ulid}")->assertNotFound();
    $this->actingAs($this->psea)->get("/feedback/{$sea->ulid}")->assertOk();
    expect(AuditLog::where('action', 'feedback.restricted_viewed')->count())->toBe(1)
        // The audit trail never names the category of a restricted case.
        ->and(AuditLog::where('action', 'feedback.received')->where('subject_id', $sea->id)->value('properties'))->toBeNull();

    // Statistics count restricted cases as numbers only.
    expect(DashboardKpis::for($this->makeUser('country_director', $this->co))->feedback()['open'])->toBe(2);
});

it('stores contact details encrypted and reveals them only with permission, logged', function () {
    $case = logCase($this, 'eligibility_inquiry');
    expect(DB::table('feedback_cases')->value('complainant_phone'))->not->toContain('111222')
        ->and($case->fresh()->complainant_phone)->toBe('+970599111222');

    $this->actingAs($this->makeUser('project_manager', $this->co))->postJson("/feedback/{$case->ulid}/reveal")->assertNotFound();
    $this->actingAs($this->cfm)->postJson("/feedback/{$case->ulid}/reveal")->assertOk()->assertJsonPath('phone', '+970599111222');
    expect(AuditLog::where('action', 'feedback.contact_revealed')->count())->toBe(1);
});

it('computes due dates in working days, skipping Friday', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-23 10:00')); // Wednesday
    $case = logCase($this, 'information_request'); // low: acknowledge 3, resolve 14 working days

    expect($case->acknowledge_due_at->toDateString())->toBe('2026-12-27') // Thu, (Fri skipped), Sat, Sun
        ->and($case->resolve_due_at->toDateString())->toBe('2027-01-09'); // 14 working days, three Fridays skipped

    Carbon::setTestNow(Carbon::parse('2027-01-10'));
    expect(FeedbackCase::overdue()->count())->toBe(1);
    Carbon::setTestNow();
});

it('never assigns a case to the staff member it concerns, or to someone who cannot handle it', function () {
    $other = $this->makeUser('cfm_officer', $this->co);
    $case = logCase($this, 'staff_conduct', ['concerned_user_id' => $other->id]);
    $manage = app(ManageFeedbackCase::class);

    expect(fn () => $manage->assign($case, $other, $this->cfm))->toThrow(fn (\App\Modules\Core\Exceptions\BusinessRuleException $e) => expect($e->errorCode)->toBe('feedback_assignee_concerned'));
    expect(fn () => $manage->assign($case, $this->officer, $this->cfm))->toThrow(\App\Modules\Core\Exceptions\BusinessRuleException::class);
    // A restricted case can only go to a restricted focal point.
    $fraud = logCase($this, 'fraud');
    expect(fn () => $manage->assign($fraud, $this->cfm, $this->psea))->toThrow(\App\Modules\Core\Exceptions\BusinessRuleException::class);

    $manage->assign($case, $this->cfm, $this->cfm);
    expect($case->fresh())->assigned_to->toBe($this->cfm->id)->status->value->toBe('in_progress');
});

it('requires a resolution, records whether the complainant was informed, and reopens with a reason', function () {
    $case = logCase($this, 'redemption_code_problem');
    $this->actingAs($this->cfm);

    $this->post("/feedback/{$case->ulid}/acknowledge")->assertSessionHas('success');
    $this->post("/feedback/{$case->ulid}/close")->assertSessionHas('error', __('errors.invalid_state_transition'));
    $this->post("/feedback/{$case->ulid}/resolve")->assertSessionHas('error', __('errors.resolution_required'));
    $this->post("/feedback/{$case->ulid}/resolve", ['resolution' => 'Code re-issued'])->assertSessionHas('success');
    $this->post("/feedback/{$case->ulid}/close", ['complainant_informed' => false])->assertSessionHas('error', __('errors.reason_required'));
    $this->post("/feedback/{$case->ulid}/close", ['complainant_informed' => true])->assertSessionHas('success');
    expect($case->fresh()->status->value)->toBe('closed');

    $this->post("/feedback/{$case->ulid}/reopen")->assertSessionHas('error', __('errors.reason_required'));
    $this->post("/feedback/{$case->ulid}/reopen", ['note' => 'Still not paid'])->assertSessionHas('success');
    expect($case->fresh())->status->value->toBe('in_progress')->closed_at->toBeNull()
        ->and($case->updates()->count())->toBe(5);

    // A field officer cannot handle cases.
    $this->actingAs($this->officer)->post("/feedback/{$case->ulid}/resolve", ['resolution' => 'x'])->assertForbidden();
});

it('lets a hotline system log cases through the API without reading them back', function () {
    Sanctum::actingAs($this->officer, ['feedback:create']);
    $this->postJson('/api/v1/feedback-cases', ['channel' => 'hotline', 'category' => 'fraud', 'description' => 'Fictional report', 'anonymous' => true])
        ->assertCreated()
        ->assertJsonPath('data.status', 'received')
        ->assertJson(fn ($json) => $json->where('data.reference', fn ($r) => str_starts_with($r, 'CFM-GZ-'))->etc());
    $this->postJson('/api/v1/feedback-cases', ['channel' => 'fax', 'category' => 'x', 'description' => ''])->assertJsonValidationErrors(['channel', 'category', 'description']);
    $this->getJson('/api/v1/feedback-cases')->assertStatus(405);

    Sanctum::actingAs($this->officer, ['beneficiaries:read']);
    $this->postJson('/api/v1/feedback-cases', ['channel' => 'hotline', 'category' => 'suggestion', 'description' => 'Fictional'])->assertForbidden();
    expect(FeedbackCase::first()->complainant_name)->toBeNull();
});

it('exports households to Excel without phone or ID numbers, and logs the export', function () {
    $this->makeHousehold($this->foA, ['head_name' => 'Huda Test Shawa', 'phone' => '+970591234567']);
    $director = $this->makeUser('country_director', $this->co);

    $csv = $this->actingAs($director)->get('/exports/households')->assertOk()->streamedContent();
    expect($csv)->toStartWith("\xEF\xBB\xBF")
        ->toContain('H. T. S.')          // no personal-data permission: initials only
        ->not->toContain('Huda')
        ->not->toContain('1234567');

    $pm = $this->makeUser('project_manager', $this->co);
    expect($this->actingAs($pm)->get('/exports/households')->streamedContent())->toContain('Huda Test Shawa');
    expect(AuditLog::where('action', 'export.households')->count())->toBe(2);

    $this->actingAs($this->officer)->get('/exports/households')->assertForbidden();
});
