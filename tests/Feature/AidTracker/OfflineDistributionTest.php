<?php

use App\Modules\Core\Support\BlindIndex;
use App\Modules\Distributions\Http\Controllers\OfflineController;
use App\Modules\Distributions\Models\Distribution;
use App\Modules\Distributions\Models\DistributionRecipient;
use Tests\Feature\AidTracker\AidTestHelpers;

uses(AidTestHelpers::class);

beforeEach(function () {
    $this->setUpOrganisation();
    $this->project = $this->activeProject($this->co);
    $this->pm = $this->makeUser('project_manager', $this->co);
    $this->officer = $this->makeUser('field_officer', $this->foA);
    foreach (range(1, 3) as $i) {
        $this->makeEligible($this->project, $this->makeHousehold($this->foA, ['head_name' => 'Suad Hamdan Abu Ali']));
    }
    $this->makeEligible($this->project, $this->makeHousehold($this->foB));
    $this->actingAs($this->pm)->post("/projects/{$this->project->ulid}/distributions", ['title' => 'R', 'modality' => 'cash',
        'planned_date' => now()->toDateString(), 'location' => 'Point', 'cash_amount' => 300]);
    $this->d = Distribution::sole();
    $this->post("/distributions/{$this->d->ulid}/generate-list");
    $this->post("/distributions/{$this->d->ulid}/start");
});

it('packs only what the point needs: short names, own office, salted code hashes', function () {
    $pack = $this->actingAs($this->officer)->get("/distributions/{$this->d->ulid}/offline")->assertOk()->viewData('page')['props']['pack'];
    $r = DistributionRecipient::where('ulid', $pack['recipients'][0]['id'])->first();

    expect($pack['recipients'])->toHaveCount(3)                                       // office B's household is not on this device
        ->and($pack['recipients'][0]['name'])->toBe('Suad H. A. A.')
        ->and($pack['recipients'][0]['code_hash'])->toBe(hash('sha256', $pack['salt'].BlindIndex::normaliseCode($r->redemption_code)))
        ->and(json_encode($pack))->not->toContain($r->redemption_code)->not->toContain('Hamdan');
    expect(OfflineController::shortName('سعاد حمدان أبو علي'))->toBe('سعاد ح. أ. ع.');
});

it('syncs receipts once, keeps the device time, and reports what was refused', function () {
    [$a, $b, $c] = DistributionRecipient::whereHas('household', fn ($h) => $h->where('office_id', $this->foA->id))->orderBy('id')->get();
    DistributionRecipient::query()->update(['created_at' => now()->subDay()]);                          // list made the day before
    $c->update(['status' => 'received', 'received_at' => now(), 'received_by' => $this->pm->id]);  // someone else already served C
    $other = DistributionRecipient::whereHas('household', fn ($h) => $h->where('office_id', $this->foB->id))->first();
    $at = now()->subHours(2)->toIso8601String();
    $items = [
        ['ref' => 'dev-1', 'recipient' => $a->ulid, 'at' => $at, 'proxy' => 'Fictional Proxy'],
        ['ref' => 'dev-2', 'recipient' => $b->ulid, 'at' => now()->addDay()->toIso8601String()],   // device clock ahead
        ['ref' => 'dev-3', 'recipient' => $c->ulid, 'at' => $at],
        ['ref' => 'dev-4', 'recipient' => $other->ulid, 'at' => $at],                            // another office
    ];

    $res = $this->actingAs($this->officer)->postJson("/distributions/{$this->d->ulid}/offline/sync", ['items' => $items])->assertOk()->json();
    expect(collect($res['results'])->pluck('result', 'ref')->all())
        ->toBe(['dev-1' => 'ok', 'dev-2' => 'ok', 'dev-3' => 'receipt_already_recorded', 'dev-4' => 'not_found']);
    expect($a->fresh()->received_at->toIso8601String())->toBe($at)->and($a->fresh()->receipt_channel)->toBe('offline')
        ->and($a->fresh()->proxy_name)->toBe('Fictional Proxy')
        ->and($b->fresh()->received_at->lte(now()))->toBeTrue();

    // The same batch sent again (lost answer) is accepted without recording twice.
    $again = $this->postJson("/distributions/{$this->d->ulid}/offline/sync", ['items' => array_slice($items, 0, 2)])->json('results');
    expect(collect($again)->pluck('result')->all())->toBe(['ok', 'ok'])
        ->and(DistributionRecipient::where('status', 'received')->count())->toBe(3);
});

it('refuses receipts once the distribution is closed and hides the page from others', function () {
    $a = DistributionRecipient::whereHas('household', fn ($h) => $h->where('office_id', $this->foA->id))->first();
    $this->actingAs($this->pm)->post("/distributions/{$this->d->ulid}/close");
    $res = $this->actingAs($this->officer)->postJson("/distributions/{$this->d->ulid}/offline/sync", ['items' => [
        ['ref' => 'dev-9', 'recipient' => $a->ulid, 'at' => now()->toIso8601String()]]])->json('results.0');
    expect($res['result'])->toBe('distribution_not_in_progress');
    $this->actingAs($this->makeUser('warehouse_keeper', $this->foA))->get("/distributions/{$this->d->ulid}/offline")->assertNotFound();
});
