<?php

namespace App\Modules\Monitoring\Providers;

use App\Modules\Core\Support\ModuleServiceProvider;

class MonitoringServiceProvider extends ModuleServiceProvider
{
    protected function modulePath(): string
    {
        return dirname(__DIR__);
    }
}
