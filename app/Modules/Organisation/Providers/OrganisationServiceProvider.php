<?php

namespace App\Modules\Organisation\Providers;

use App\Modules\Core\Support\ModuleServiceProvider;

class OrganisationServiceProvider extends ModuleServiceProvider
{
    protected function modulePath(): string
    {
        return dirname(__DIR__);
    }
}
