<?php

namespace App\Modules\Programmes\Providers;

use App\Modules\Core\Support\ModuleServiceProvider;
use App\Modules\Programmes\Models\Project;
use App\Modules\Programmes\Policies\ProjectPolicy;
use Illuminate\Support\Facades\Gate;

class ProgrammesServiceProvider extends ModuleServiceProvider
{
    protected function modulePath(): string
    {
        return dirname(__DIR__);
    }

    public function boot(): void
    {
        parent::boot();
        Gate::policy(Project::class, ProjectPolicy::class);
    }
}
