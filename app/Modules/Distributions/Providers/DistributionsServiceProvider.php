<?php

namespace App\Modules\Distributions\Providers;

use App\Modules\Core\Support\ModuleServiceProvider;

class DistributionsServiceProvider extends ModuleServiceProvider
{
    protected function modulePath(): string
    {
        return dirname(__DIR__);
    }
}
