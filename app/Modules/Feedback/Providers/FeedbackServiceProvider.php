<?php

namespace App\Modules\Feedback\Providers;

use App\Modules\Core\Support\ModuleServiceProvider;

class FeedbackServiceProvider extends ModuleServiceProvider
{
    protected function modulePath(): string
    {
        return dirname(__DIR__);
    }
}
