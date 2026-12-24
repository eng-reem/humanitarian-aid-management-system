<?php

namespace App\Modules\Inventory\Providers;

use App\Modules\Core\Support\ModuleServiceProvider;

class InventoryServiceProvider extends ModuleServiceProvider
{
    protected function modulePath(): string
    {
        return dirname(__DIR__);
    }
}
