<?php

namespace App\Modules\Messaging\Providers;

use App\Modules\Core\Support\ModuleServiceProvider;
use App\Modules\Messaging\Contracts\SmsGateway;
use App\Modules\Messaging\Gateways\LogSmsGateway;

class MessagingServiceProvider extends ModuleServiceProvider
{
    protected function modulePath(): string
    {
        return dirname(__DIR__);
    }

    public function register(): void
    {
        // Only the log driver exists in this release; a real provider binds its own class here.
        $this->app->bind(SmsGateway::class, fn () => match (config('aid.sms.driver')) {
            default => new LogSmsGateway,
        });
    }
}
