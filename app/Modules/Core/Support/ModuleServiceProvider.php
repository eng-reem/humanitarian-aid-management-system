<?php

namespace App\Modules\Core\Support;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Base provider for a module: loads its web routes (session auth, Inertia)
 * and its versioned API routes (Sanctum tokens) if the files exist.
 */
abstract class ModuleServiceProvider extends ServiceProvider
{
    abstract protected function modulePath(): string;

    public function boot(): void
    {
        $web = $this->modulePath().'/Routes/web.php';
        $api = $this->modulePath().'/Routes/api_v1.php';

        if (file_exists($web)) {
            Route::middleware(['web', 'auth'])->group($web);
        }
        if (file_exists($api)) {
            Route::middleware(['api', 'auth:sanctum'])->prefix('api/v1')->name('api.v1.')->group($api);
        }
    }
}
