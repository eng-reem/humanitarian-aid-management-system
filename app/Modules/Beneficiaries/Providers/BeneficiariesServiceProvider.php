<?php

namespace App\Modules\Beneficiaries\Providers;

use App\Modules\Beneficiaries\Models\Household;
use App\Modules\Beneficiaries\Policies\HouseholdPolicy;
use App\Modules\Core\Support\ModuleServiceProvider;
use Illuminate\Support\Facades\Gate;

class BeneficiariesServiceProvider extends ModuleServiceProvider
{
    protected function modulePath(): string
    {
        return dirname(__DIR__);
    }

    public function boot(): void
    {
        parent::boot();
        Gate::policy(Household::class, HouseholdPolicy::class);
    }
}
