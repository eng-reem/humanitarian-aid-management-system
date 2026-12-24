<?php

namespace App\Modules\Core\Providers;

use App\Modules\Core\Console\DailyAlerts;
use App\Modules\Core\Console\GenerateKeys;
use App\Modules\Core\Http\Controllers\Api\TokenController;
use App\Modules\Core\Http\Controllers\AuditLogController;
use App\Modules\Core\Support\BlindIndex;
use App\Modules\Core\Support\DataEncrypter;
use App\Modules\Core\Support\ModuleServiceProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

class CoreServiceProvider extends ModuleServiceProvider
{
    protected function modulePath(): string
    {
        return dirname(__DIR__);
    }

    public function register(): void
    {
        $this->app->singleton(DataEncrypter::class, fn () => new DataEncrypter);
        $this->app->singleton(BlindIndex::class, fn () => new BlindIndex);
    }

    public function boot(): void
    {
        parent::boot();

        // Public routes: token issue (rate-limited per IP) and language switch.
        Route::middleware(['api', 'throttle:5,1'])->prefix('api/v1')
            ->post('auth/tokens', [TokenController::class, 'store'])->name('api.v1.tokens.store');
        Route::middleware('web')->get('locale/{locale}', [AuditLogController::class, 'locale'])->name('locale');

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(60)->by($request->user()?->id ?: $request->ip()));

        if ($this->app->runningInConsole()) {
            $this->commands([GenerateKeys::class, DailyAlerts::class]);
        }
        $this->callAfterResolving(\Illuminate\Console\Scheduling\Schedule::class, fn ($schedule) => $schedule->command('aid:daily-alerts')->dailyAt('07:00'));
    }
}
