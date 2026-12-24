<?php

use App\Modules\Inventory\Http\Controllers\InventoryController;
use App\Modules\Inventory\Http\Controllers\WarehouseController;
use Illuminate\Support\Facades\Route;

Route::get('inventory', [InventoryController::class, 'index'])->name('inventory.index');
Route::get('inventory/warehouses/create', [WarehouseController::class, 'create'])->name('warehouses.create');
Route::post('inventory/warehouses', [WarehouseController::class, 'store'])->name('warehouses.store');
Route::get('inventory/{warehouse}/edit', [WarehouseController::class, 'edit'])->name('warehouses.edit');
Route::put('inventory/{warehouse}', [WarehouseController::class, 'update'])->name('warehouses.update');
Route::get('inventory/{warehouse}', [InventoryController::class, 'show'])->name('inventory.show');
Route::post('inventory/{warehouse}/receipts', [InventoryController::class, 'receive'])->name('inventory.receive');
Route::post('inventory/{warehouse}/write-offs', [InventoryController::class, 'writeOff'])->name('inventory.write-off');
Route::get('exports/inventory/{warehouse}', [InventoryController::class, 'export'])->name('inventory.export');
Route::post('distributions/{distribution}/dispatch', [InventoryController::class, 'dispatch'])->name('inventory.dispatch');
