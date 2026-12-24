<?php

namespace App\Modules\DataQuality\Providers;

use App\Modules\Core\Support\ModuleServiceProvider;
use App\Modules\DataQuality\Actions\DetectDuplicates;
use Illuminate\Console\Scheduling\Schedule;

class DataQualityServiceProvider extends ModuleServiceProvider
{
    protected function modulePath(): string
    {
        return dirname(__DIR__);
    }

    public function boot(): void
    {
        parent::boot();
        // Nightly duplicate scan (also available on demand from the review screen).
        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule
            ->call(fn () => app(DetectDuplicates::class)->run())->dailyAt('02:00')->name('aid:detect-duplicates'));
        // Data retention: erase personal data whose period is over.
        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule->command('aid:retention')->dailyAt('03:00'));
        if ($this->app->runningInConsole()) {
            $this->commands([\App\Modules\DataQuality\Console\ApplyRetentionCommand::class]);
        }
    }
}
