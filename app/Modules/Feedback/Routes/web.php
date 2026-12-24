<?php

use App\Modules\Feedback\Http\Controllers\FeedbackController;
use Illuminate\Support\Facades\Route;

Route::get('feedback', [FeedbackController::class, 'index'])->name('feedback.index');
Route::get('feedback/create', [FeedbackController::class, 'create'])->name('feedback.create');
Route::post('feedback', [FeedbackController::class, 'store'])->name('feedback.store');
Route::get('feedback/{case}', [FeedbackController::class, 'show'])->name('feedback.show');
Route::post('feedback/{case}/assign', [FeedbackController::class, 'assign'])->name('feedback.assign');
Route::post('feedback/{case}/refer', [FeedbackController::class, 'refer'])->name('feedback.refer');
Route::post('feedback/{case}/notes', [FeedbackController::class, 'note'])->name('feedback.note');
Route::post('feedback/{case}/reveal', [FeedbackController::class, 'reveal'])->name('feedback.reveal');
Route::post('feedback/{case}/{transition}', [FeedbackController::class, 'transition'])
    ->whereIn('transition', ['acknowledge', 'start', 'resolve', 'close', 'reopen'])->name('feedback.transition');
