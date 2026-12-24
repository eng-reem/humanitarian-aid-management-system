<?php

namespace App\Modules\Beneficiaries\Policies;

use App\Models\User;
use App\Modules\Beneficiaries\Models\Household;

class HouseholdPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->allows('beneficiaries.view', 'beneficiaries:read');
    }

    public function view(User $user, Household $household): bool
    {
        return $this->viewAny($user) && $user->canSeeOffice($household->office_id);
    }

    public function create(User $user): bool
    {
        return $user->allows('beneficiaries.register', 'beneficiaries:write');
    }

    public function update(User $user, Household $household): bool
    {
        return $user->allows('beneficiaries.update', 'beneficiaries:write') && $user->canSeeOffice($household->office_id) && $household->status !== 'anonymised';
    }

    public function reveal(User $user, Household $household): bool
    {
        return $user->allows('beneficiaries.sensitive.reveal', 'beneficiaries:reveal') && $user->canSeeOffice($household->office_id) && $household->status !== 'anonymised';
    }
}
