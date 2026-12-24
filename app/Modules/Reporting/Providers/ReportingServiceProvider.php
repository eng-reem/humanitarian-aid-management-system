<?php

namespace App\Modules\Reporting\Providers;

use App\Modules\Core\Support\ModuleServiceProvider;

class ReportingServiceProvider extends ModuleServiceProvider
{
    protected function modulePath(): string
    {
        return dirname(__DIR__);
    }
}
