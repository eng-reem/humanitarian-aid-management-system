<?php

namespace Tests\Feature\AidTracker;

use App\Models\User;
use App\Modules\Beneficiaries\Actions\ManageEnrolment;
use App\Modules\Beneficiaries\Actions\RegisterHousehold;
use App\Modules\Beneficiaries\Models\Household;
use App\Modules\Organisation\Models\Office;
use App\Modules\Programmes\Models\Project;
use Database\Seeders\RolesAndPermissionsSeeder;

/** Small, readable fixtures: two field offices under one country office. */
trait AidTestHelpers
{
    protected Office $hq;

    protected Office $co;

    protected Office $foA;

    protected Office $foB;

    protected function setUpOrganisation(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->hq = Office::create(['code' => 'HQ', 'type' => 'hq', 'name_en' => 'HQ', 'name_ar' => 'المقر']);
        $this->co = Office::create(['parent_id' => $this->hq->id, 'code' => 'CO-GZ', 'type' => 'country', 'country_code' => 'PS', 'name_en' => 'Gaza CO', 'name_ar' => 'غزة']);
        $this->foA = Office::create(['parent_id' => $this->co->id, 'code' => 'FO-A', 'type' => 'field', 'country_code' => 'JO', 'name_en' => 'FO A', 'name_ar' => 'أ']);
        $this->foB = Office::create(['parent_id' => $this->co->id, 'code' => 'FO-B', 'type' => 'field', 'country_code' => 'JO', 'name_en' => 'FO B', 'name_ar' => 'ب']);
    }

    protected function makeUser(string $role, Office $office): User
    {
        $user = User::factory()->create(['office_id' => $office->id, 'is_active' => true]);
        $user->assignRole($role);

        return $user;
    }

    protected function householdData(Office $office, array $overrides = []): array
    {
        return array_merge([
            'office_id' => $office->id, 'head_name' => 'Amal Test Haddad', 'head_gender' => 'f', 'head_birth_year' => 1980,
            'phone' => '059'.random_int(1000000, 9999999), 'national_id' => (string) random_int(400000000, 999999999),
            'governorate' => 'north_gaza', 'district' => 'jabalia', 'size' => 5, 'females' => 3, 'males' => 2,
            'children_under_5' => 1, 'elderly' => 0, 'disabled_members' => 0, 'displacement_status' => 'resident', 'consent' => true,
        ], $overrides);
    }

    protected function makeHousehold(Office $office, array $overrides = []): Household
    {
        return app(RegisterHousehold::class)->create($this->householdData($office, $overrides), $this->makeUser('field_officer', $office)->id);
    }

    protected function activeProject(Office $office, array $overrides = []): Project
    {
        return Project::create(array_merge([
            'code' => 'GRI-GZ-2026-'.random_int(100, 999), 'name' => 'Test project', 'office_id' => $office->id, 'sector' => 'food_security',
            'donor_name' => 'Fictional donor', 'status' => 'active', 'start_date' => now()->subMonth(), 'end_date' => now()->addYear(),
            'budget' => 1000, 'currency' => 'ILS',
        ], $overrides));
    }

    /** A fictional donor's grant allocated to the project (needed to activate it). */
    protected function fundProject(Project $project, float $amount = 1000, array $grant = []): \App\Modules\Programmes\Models\Grant
    {
        $donor = \App\Modules\Programmes\Models\Donor::firstOrCreate(['name' => 'Fictional Donor'], ['type' => 'foundation']);
        $g = \App\Modules\Programmes\Models\Grant::create(array_merge([
            'donor_id' => $donor->id, 'office_id' => $project->office_id, 'donor_reference' => 'FD-'.random_int(1000, 9999), 'title' => 'Test grant',
            'amount' => max($amount, 1), 'currency' => 'ILS', 'exchange_rate' => 1, 'start_date' => '2025-01-01', 'end_date' => '2028-12-31', 'status' => 'active',
        ], $grant));
        $g->allocations()->create(['project_id' => $project->id, 'amount' => $amount]);

        return $g;
    }

    /** Enrols and makes eligible through the real two-step Actions. */
    protected function makeEligible(Project $project, Household $household): void
    {
        $actions = app(ManageEnrolment::class);
        $enrolment = $actions->enrol($project, $household);
        $actions->verify($enrolment, $this->makeUser('field_officer', $this->co), true);
        $actions->decide($enrolment, $this->makeUser('project_manager', $this->co), true);
    }
}
