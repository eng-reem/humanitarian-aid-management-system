<?php

use App\Modules\Coordination\Models\PartnerAssistance;
use App\Modules\Coordination\Support\CoordinationHash;
use App\Modules\Distributions\Models\Distribution;
use App\Modules\Distributions\Models\DistributionRecipient;
use Illuminate\Http\UploadedFile;
use Tests\Feature\AidTracker\AidTestHelpers;

uses(AidTestHelpers::class);

beforeEach(function () {
    $this->setUpOrganisation();
    $this->project = $this->activeProject($this->co);
    $this->pm = $this->makeUser('project_manager', $this->co);
    $this->a = $this->makeHousehold($this->foA, ['national_id' => '401234567']);
    $this->b = $this->makeHousehold($this->foA, ['national_id' => '407654321']);
    foreach ([$this->a, $this->b] as $h) {
        $this->makeEligible($this->project, $h);
    }
});

function partnerFile(array $rows): UploadedFile
{
    $csv = "id_hash,assistance_type,assisted_on\n".implode("\n", array_map(fn ($r) => implode(',', $r), $rows))."\n";

    return UploadedFile::fake()->createWithContent('partner.csv', $csv);
}

it('hashes ID numbers with the shared key only, the same way for every way of writing them', function () {
    expect($this->a->coordination_hash)->toBe(hash_hmac('sha256', '401234567', 'test-coordination-key'))
        ->and(CoordinationHash::of('٤٠١٢٣٤٥٦٧'))->toBe($this->a->coordination_hash)
        ->and($this->a->coordination_hash)->not->toBe($this->a->national_id_index);
});

it('loads a partner list, matches our households and leaves them out of the next list', function () {
    $this->actingAs($this->pm)->post('/coordination/imports', ['partner' => 'Fictional Partner', 'file' => partnerFile([
        [CoordinationHash::of('401234567'), 'food', now()->toDateString()],
        [hash('sha256', 'someone we do not know'), 'food', now()->toDateString()],
        ['not-a-hash', 'food', now()->toDateString()],
        [CoordinationHash::of('407654321'), 'cash', now()->toDateString()],
    ])])->assertSessionHas('success', __('coord.imported', ['rows' => 3, 'matched' => 2, 'rejected' => 1]));
    expect(PartnerAssistance::whereNotNull('household_id')->count())->toBe(2);

    $this->post("/projects/{$this->project->ulid}/distributions", ['title' => 'R', 'modality' => 'food_parcel',
        'planned_date' => now()->addDays(5)->toDateString(), 'location' => 'Point', 'items_per_household' => 1]);
    $distribution = Distribution::sole();
    $this->post("/distributions/{$distribution->ulid}/generate-list", ['skip_partner_assisted' => true])
        ->assertSessionHas('success', fn ($m) => str_contains($m, __('coord.skipped', ['count' => 1])));
    expect($distribution->recipients()->pluck('household_id')->all())->toBe([$this->b->id]);   // B got cash, not food

    // Shown in the household history.
    $history = collect($this->get("/households/{$this->a->ulid}")->viewData('page')['props']['history'])->pluck('type');
    expect($history)->toContain('partner_assisted');
});

it('shares only hashed IDs of households we assisted, and rejects files in another format', function () {
    $this->actingAs($this->pm);
    $this->post("/projects/{$this->project->ulid}/distributions", ['title' => 'R', 'modality' => 'cash', 'planned_date' => now()->toDateString(),
        'location' => 'Point', 'cash_amount' => 300]);
    $this->post('/distributions/'.Distribution::sole()->ulid.'/generate-list');
    DistributionRecipient::where('household_id', $this->a->id)->update(['status' => 'received', 'received_at' => now()]);

    $csv = $this->get('/coordination/export?from='.now()->subDay()->toDateString().'&to='.now()->toDateString())->assertOk()->streamedContent();
    expect($csv)->toContain($this->a->coordination_hash.',cash,'.now()->toDateString())
        ->not->toContain($this->b->coordination_hash)->not->toContain('401234567')->not->toContain($this->a->head_name);

    $this->post('/coordination/imports', ['partner' => 'X', 'file' => UploadedFile::fake()->createWithContent('x.csv', "name,id\nA,1\n")])
        ->assertSessionHas('error', __('errors.coordination_bad_file'));
    $this->actingAs($this->makeUser('field_officer', $this->foA))->get('/coordination')->assertForbidden();
});
