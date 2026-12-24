<?php

use App\Modules\Core\Http\Controllers\AuditLogController;
use Illuminate\Support\Facades\Route;

Route::get('audit', [AuditLogController::class, 'index'])->name('audit.index');
Route::get('notifications', [\App\Modules\Core\Http\Controllers\NotificationController::class, 'index'])->name('notifications.index');
Route::get('notifications/{id}/open', [\App\Modules\Core\Http\Controllers\NotificationController::class, 'open'])->name('notifications.open');
Route::post('notifications/read-all', [\App\Modules\Core\Http\Controllers\NotificationController::class, 'readAll'])->name('notifications.read-all');
