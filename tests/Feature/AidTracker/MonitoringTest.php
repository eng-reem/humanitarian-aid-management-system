<?php

use App\Modules\Distributions\Models\DistributionRecipient;
use App\Modules\Feedback\Models\FeedbackCase;
use App\Modules\Monitoring\Models\PdmInterview;
use App\Modules\Monitoring\Models\PdmSurvey;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\AidTracker\AidTestHelpers;

uses(AidTestHelpers::class);

beforeEach(function () {
    $this->setUpOrganisation();
    $this->project = $this->activeProject($this->co);
    $this->pm = $this->makeUser('project_manager', $this->co);
    $this->officer = $this->makeUser('field_officer', $this->foA);
    foreach (range(1, 12) as $i) {
        $this->makeEligible($this->project, $this->makeHousehold($this->foA));
    }
    Sanctum::actingAs($this->pm, ['distributions:read', 'distributions:write']);
    $this->distributionId = $this->postJson('/api/v1/distributions', ['project_id' => $this->project->ulid, 'title' => 'R', 'modality' => 'food_parcel',
        'planned_date' => now()->toDateString(), 'location' => 'Point', 'items_per_household' => 1])->json('data.id');
    $this->postJson("/api/v1/distributions/{$this->distributionId}/generate-list");
});

function answers(array $over = []): array
{
    return ['method' => 'phone', 'answers' => array_merge(['received_full' => 'full', 'quality' => '4', 'waiting_time' => 'under_1h', 'safe_travel' => 'yes',
        'informed_by' => 'sms', 'asked_to_pay' => 'no', 'knows_how_to_complain' => 'yes', 'satisfaction' => '5'], $over)];
}

it('samples only households that received assistance and alerts their field office', function () {
    $this->actingAs($this->pm)->post("/distributions/{$this->distributionId}/pdm")->assertSessionHas('error', __('errors.pdm_distribution_not_started'));
    $this->post("/distributions/{$this->distributionId}/start");
    $this->post("/distributions/{$this->distributionId}/pdm")->assertSessionHas('error', __('errors.pdm_no_recipients'));

    DistributionRecipient::orderBy('id')->limit(11)->update(['status' => 'received', 'received_at' => now()]);
    $this->post("/distributions/{$this->distributionId}/pdm")->assertRedirect();
    $survey = PdmSurvey::sole();
    expect($survey->sample_size)->toBe(10)                                    // 10% of 11, but at least 10
        ->and(PdmInterview::whereHas('household', fn ($h) => $h->whereIn('id', DistributionRecipient::where('status', 'listed')->pluck('household_id')))->count())->toBe(0)
        ->and($this->officer->notifications()->first()->data['type'])->toBe('pdm_assigned');
    $this->post("/distributions/{$this->distributionId}/pdm")->assertSessionHas('error', __('errors.pdm_exists'));
});

it('records answers, retries no-answer calls three times, and turns payment demands into restricted cases', function () {
    $this->actingAs($this->pm)->post("/distributions/{$this->distributionId}/start");
    DistributionRecipient::query()->update(['status' => 'received', 'received_at' => now()]);
    $this->post("/distributions/{$this->distributionId}/pdm");
    [$a, $b, $c] = PdmInterview::orderBy('id')->take(3)->get();

    $this->actingAs($this->officer)->get("/monitoring/interviews/{$a->ulid}")->assertOk()->assertInertia(fn ($p) => $p->where('household.phone', $a->household->phone));
    $this->post("/monitoring/interviews/{$a->ulid}", ['outcome' => 'completed', 'method' => 'phone', 'answers' => ['received_full' => 'full']])->assertSessionHasErrors('answers.quality');
    $this->post("/monitoring/interviews/{$a->ulid}", ['outcome' => 'completed'] + answers(['satisfaction' => '3']))->assertRedirect("/monitoring/interviews/{$b->ulid}");

    foreach (range(1, 3) as $i) {
        $this->post("/monitoring/interviews/{$b->ulid}", ['outcome' => 'unreachable', 'method' => 'phone']);
    }
    $this->post("/monitoring/interviews/{$b->ulid}", ['outcome' => 'unreachable', 'method' => 'phone'])->assertSessionHas('error', __('errors.pdm_already_done'));

    $this->post("/monitoring/interviews/{$c->ulid}", ['outcome' => 'completed', 'payment_details' => 'Fictional: asked for 20 ILS at the gate'] + answers(['asked_to_pay' => 'yes', 'satisfaction' => '1']));
    $case = FeedbackCase::sole();
    expect($case->category)->toBe('fraud')->and($case->sensitivity)->toBe('restricted')->and($case->channel)->toBe('monitoring_call')
        ->and($case->household_id)->toBe($c->household_id)->and($case->description)->toContain('20 ILS')
        ->and($c->fresh()->feedback_case_id)->toBe($case->id);

    // Results: aggregated only; the officer cannot see who reported.
    $r = $this->actingAs($this->pm)->get('/monitoring/'.PdmSurvey::sole()->ulid);
    $results = $r->viewData('page')['props']['results'];
    expect($results['completed'])->toBe(2)->and($results['unreachable'])->toBe(1)->and($results['asked_to_pay'])->toBe(1)
        ->and($results['satisfaction'])->toBe(2.0)->and($results['received_full'])->toEqual(100);

    // The project report carries the summary.
    $report = $this->get("/projects/{$this->project->ulid}/report")->viewData('page')['props']['report'];
    expect($report['pdm']['completed'])->toBe(2);

    // Other field offices cannot open these households; closing stops further calls.
    $this->actingAs($this->makeUser('field_officer', $this->foB))->get("/monitoring/interviews/{$a->ulid}")->assertNotFound();
    $this->actingAs($this->pm)->post('/monitoring/'.PdmSurvey::sole()->ulid.'/close');
    $d = PdmInterview::where('status', 'pending')->first();
    $this->actingAs($this->officer)->post("/monitoring/interviews/{$d->ulid}", ['outcome' => 'refused', 'method' => 'phone'])->assertSessionHas('error', __('errors.pdm_closed'));
});

it('lists surveys for managers and waiting calls for field officers', function () {
    $this->actingAs($this->pm)->post("/distributions/{$this->distributionId}/start");
    DistributionRecipient::query()->update(['status' => 'received', 'received_at' => now()]);
    $this->post("/distributions/{$this->distributionId}/pdm");
    $this->get('/monitoring')->assertOk()->assertInertia(fn ($p) => $p->where('surveys.data.0.results.sampled', 10));
    $this->actingAs($this->officer)->get('/monitoring')->assertOk()->assertInertia(fn ($p) => $p->where('myPending', 10));
    $this->actingAs($this->makeUser('warehouse_keeper', $this->foA))->get('/monitoring')->assertForbidden();
});
