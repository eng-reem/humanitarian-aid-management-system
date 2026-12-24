<?php

namespace App\Modules\Coordination\Providers;

use App\Modules\Core\Support\ModuleServiceProvider;

class CoordinationServiceProvider extends ModuleServiceProvider
{
    protected function modulePath(): string
    {
        return dirname(__DIR__);
    }
}
