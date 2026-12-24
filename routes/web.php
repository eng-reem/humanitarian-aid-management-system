<?php

use Illuminate\Support\Facades\Route;

// Module web routes live in app/Modules/<Module>/Routes/web.php.
Route::redirect('/', '/dashboard')->name('home');

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
