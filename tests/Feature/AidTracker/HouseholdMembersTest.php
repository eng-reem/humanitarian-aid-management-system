<?php

use App\Modules\Beneficiaries\Models\Household;
use App\Modules\DataQuality\Actions\AnonymiseHousehold;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\AidTracker\AidTestHelpers;

uses(AidTestHelpers::class);

beforeEach(fn () => $this->setUpOrganisation());

/** Head (female, 1980) + husband, a toddler, a grandmother with a disability. */
function withMembers(array $extra = []): array
{
    $year = now()->year;

    return ['members' => array_merge([
        ['full_name' => 'Samir Test Haddad', 'sex' => 'm', 'birth_year' => 1978, 'relationship' => 'spouse'],
        ['full_name' => 'Lina Samir Haddad', 'sex' => 'f', 'birth_year' => $year - 2, 'relationship' => 'child'],
        ['full_name' => 'Huda Old Haddad', 'sex' => 'f', 'birth_year' => $year - 70, 'relationship' => 'parent', 'disability' => true],
    ], $extra)];
}

function counts(Household $h): array
{
    return $h->only(['size', 'females', 'males', 'children_under_5', 'elderly', 'disabled_members']);
}

it('registers a family member by member and computes the counts from the list, ignoring typed counts', function () {
    $officer = $this->makeUser('field_officer', $this->foA);
    $data = $this->householdData($this->foA, ['size' => 9, 'females' => 9, 'males' => 0]) + withMembers();
    $this->actingAs($officer)->post('/households', $data)->assertRedirect();

    $h = Household::latest('id')->first();
    expect($h->members_recorded)->toBeTrue()
        ->and(counts($h))->toBe(['size' => 4, 'females' => 3, 'males' => 1, 'children_under_5' => 1, 'elderly' => 1, 'disabled_members' => 1])
        ->and($h->members()->where('is_head', true)->value('full_name'))->toBe('Amal Test Haddad')
        ->and($h->vulnerability_score)->toBe(Household::scoreFor($h->getAttributes()));
});

it('keeps typed counts for households registered without a list, until the list is completed', function () {
    $h = $this->makeHousehold($this->foA);   // counts only: size 5
    $officer = $this->makeUser('field_officer', $this->foA);
    expect($h->members_recorded)->toBeFalse()->and($h->members()->count())->toBe(1)->and($h->size)->toBe(5);

    $this->actingAs($officer)->post("/households/{$h->ulid}/members", ['full_name' => 'Omar Test', 'sex' => 'm', 'birth_year' => 2010, 'relationship' => 'child'])->assertSessionHas('success');
    expect($h->fresh()->size)->toBe(5);                     // still as typed

    $this->actingAs($officer)->post("/households/{$h->ulid}/members/complete")->assertSessionHas('success');
    expect($h->fresh()->members_recorded)->toBeTrue()->and($h->fresh()->size)->toBe(2);
    // Typed counts can no longer change it.
    $this->actingAs($officer)->put("/households/{$h->ulid}", ['size' => 8, 'females' => 4, 'males' => 4])->assertRedirect();
    expect($h->fresh()->size)->toBe(2);
});

it('records a member leaving with a reason, without deleting them, and recounts', function () {
    $officer = $this->makeUser('field_officer', $this->foA);
    $h = $this->makeHousehold($this->foA, withMembers());
    $grandmother = $h->members()->where('relationship', 'parent')->first();

    $this->actingAs($officer)->post("/households/{$h->ulid}/members/{$grandmother->ulid}/leave", ['reason' => 'deceased', 'left_at' => now()->toDateString()])->assertSessionHas('success');
    expect($grandmother->fresh()->left_reason)->toBe('deceased')
        ->and(counts($h->fresh()))->toMatchArray(['size' => 3, 'elderly' => 0, 'disabled_members' => 0]);

    // Twice, or the head, is refused.
    $this->actingAs($officer)->post("/households/{$h->ulid}/members/{$grandmother->ulid}/leave", ['reason' => 'other', 'left_at' => now()->toDateString()])->assertSessionHas('error');
    $head = $h->members()->where('is_head', true)->first();
    $this->actingAs($officer)->post("/households/{$h->ulid}/members/{$head->ulid}/leave", ['reason' => 'moved_out', 'left_at' => now()->toDateString()])->assertSessionHas('error');
    // Not before the household was registered, nor in the future.
    $child = $h->members()->where('relationship', 'child')->first();
    $this->actingAs($officer)->post("/households/{$h->ulid}/members/{$child->ulid}/leave", ['reason' => 'other', 'left_at' => now()->addDay()->toDateString()])->assertSessionHasErrors('left_at');

    expect(DB::table('household_members')->where('household_id', $h->id)->count())->toBe(4);
});

it('changes the head: the household head fields follow, the former head stays a member', function () {
    $officer = $this->makeUser('field_officer', $this->foA);
    $h = $this->makeHousehold($this->foA, withMembers());
    $husband = $h->members()->where('relationship', 'spouse')->first();
    $toddler = $h->members()->where('relationship', 'child')->first();

    $this->actingAs($officer)->post("/households/{$h->ulid}/members/{$toddler->ulid}/make-head", ['former_head_relationship' => 'parent'])->assertSessionHas('error');
    $this->actingAs($officer)->post("/households/{$h->ulid}/members/{$husband->ulid}/make-head", ['former_head_relationship' => 'spouse'])->assertSessionHas('success');

    $h->refresh();
    expect($h->head_name)->toBe('Samir Test Haddad')->and($h->head_gender)->toBe('m')
        ->and($h->members()->where('is_head', true)->count())->toBe(1)
        ->and($h->members()->where('full_name', 'Amal Test Haddad')->value('relationship'))->toBe('spouse');
    // Correcting the head's details from the household form updates the head member too.
    $this->actingAs($officer)->put("/households/{$h->ulid}", ['head_birth_year' => 1975])->assertRedirect();
    expect($h->members()->where('is_head', true)->value('birth_year'))->toBe(1975);
});

it('masks member names without the personal-data permission, and keeps members to their household and office', function () {
    $h = $this->makeHousehold($this->foA, withMembers());
    $other = $this->makeHousehold($this->foA, withMembers());
    $viewer = $this->makeUser('viewer', $this->foA);
    $viewer->givePermissionTo('beneficiaries.view');

    $this->actingAs($viewer)->get("/households/{$h->ulid}")->assertOk()
        ->assertInertia(fn ($page) => $page->where('household.data.members', fn ($members) => collect($members)->pluck('name')->contains('S. T. H.')
            && ! collect($members)->pluck('name')->contains('Samir Test Haddad')));

    $officerB = $this->makeUser('field_officer', $this->foB);
    $member = $h->members()->where('relationship', 'child')->first();
    $this->actingAs($officerB)->post("/households/{$h->ulid}/members", ['full_name' => 'X Y', 'sex' => 'f', 'birth_year' => 2000, 'relationship' => 'child'])->assertNotFound();
    $officerA = $this->makeUser('field_officer', $this->foA);
    $this->actingAs($officerA)->put("/households/{$other->ulid}/members/{$member->ulid}", ['full_name' => 'Hacked', 'sex' => 'f', 'birth_year' => 2000, 'relationship' => 'child'])->assertNotFound();
    $this->actingAs($viewer)->post("/households/{$h->ulid}/members", ['full_name' => 'X Y', 'sex' => 'f', 'birth_year' => 2000, 'relationship' => 'child'])->assertForbidden();
});

it('works the same through the API', function () {
    Sanctum::actingAs($this->makeUser('field_officer', $this->foA), ['beneficiaries:read', 'beneficiaries:write']);
    $res = $this->postJson('/api/v1/households', $this->householdData($this->foA) + withMembers())->assertCreated()
        ->assertJsonPath('data.size', 4)->assertJsonPath('data.members_recorded', true);
    $id = $res->json('data.id');

    $this->getJson("/api/v1/households/{$id}/members")->assertOk()->assertJsonCount(4, 'data');
    $this->postJson("/api/v1/households/{$id}/members", ['full_name' => 'New Baby', 'sex' => 'f', 'birth_year' => now()->year, 'relationship' => 'child'])
        ->assertCreated()->assertJsonPath('data.relationship', 'child')->assertJsonPath('household.size', 5)->assertJsonPath('household.children_under_5', 2);
    $this->postJson("/api/v1/households/{$id}/members", ['full_name' => 'X', 'sex' => 'x', 'birth_year' => 1800, 'relationship' => 'boss'])
        ->assertStatus(422)->assertJsonValidationErrors(['full_name', 'sex', 'birth_year', 'relationship']);
});

it('erases member names on consent withdrawal and shows member changes in the history', function () {
    $officer = $this->makeUser('field_officer', $this->foA);
    $h = $this->makeHousehold($this->foA, withMembers());
    $this->travel(1)->minutes();
    $this->actingAs($officer)->post("/households/{$h->ulid}/members", ['full_name' => 'New Baby Haddad', 'sex' => 'f', 'birth_year' => now()->year, 'relationship' => 'child']);
    $this->actingAs($officer)->get("/households/{$h->ulid}")
        ->assertInertia(fn ($page) => $page->where('history.0.type', 'member_added'));

    app(AnonymiseHousehold::class)->handle($h->fresh(), 'consent_withdrawn', $officer->id, 'in_person');
    $names = DB::table('household_members')->where('household_id', $h->id)->pluck('full_name')->unique()->values()->all();
    expect($names)->toBe(['—'])
        ->and(DB::table('household_members')->where('household_id', $h->id)->pluck('birth_year')->every(fn ($y) => $y % 10 === 0))->toBeTrue();
    $member = $h->members()->first();
    $this->actingAs($officer)->put("/households/{$h->ulid}/members/{$member->ulid}", ['full_name' => 'Back', 'sex' => 'f', 'birth_year' => 1980, 'relationship' => 'child'])->assertForbidden();
});

it('re-labels relationships when a son or daughter becomes head', function () {
    $officer = $this->makeUser('field_officer', $this->foA);
    $h = $this->makeHousehold($this->foA, withMembers([
        ['full_name' => 'Karim Samir Haddad', 'sex' => 'm', 'birth_year' => 2000, 'relationship' => 'child'],
    ]));
    $karim = $h->members()->where('full_name', 'Karim Samir Haddad')->first();
    $this->actingAs($officer)->post("/households/{$h->ulid}/members/{$karim->ulid}/make-head", ['former_head_relationship' => 'parent'])->assertSessionHas('success');

    $rel = $h->members()->pluck('relationship', 'full_name');
    expect($rel['Karim Samir Haddad'])->toBe('head')
        ->and($rel['Amal Test Haddad'])->toBe('parent')       // former head, as chosen
        ->and($rel['Samir Test Haddad'])->toBe('parent')      // was the head's spouse
        ->and($rel['Lina Samir Haddad'])->toBe('sibling');    // was a child
});
