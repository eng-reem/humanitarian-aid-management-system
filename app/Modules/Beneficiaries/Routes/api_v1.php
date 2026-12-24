<?php

use App\Modules\Beneficiaries\Http\Controllers\Api\HouseholdApiController;
use App\Modules\Beneficiaries\Http\Controllers\HouseholdMemberController;
use Illuminate\Support\Facades\Route;

Route::post('beneficiaries/duplicate-check', [HouseholdApiController::class, 'duplicateCheck'])->name('beneficiaries.duplicate-check');
Route::apiResource('households', HouseholdApiController::class)->except('destroy');
Route::post('households/{household}/reveal', [HouseholdApiController::class, 'reveal'])->middleware('throttle:30,1')->name('households.reveal');
Route::post('enrolments', [HouseholdApiController::class, 'enrol'])->name('enrolments.store');
Route::post('enrolments/{enrolment}/verify', [HouseholdApiController::class, 'verify'])->name('enrolments.verify');
Route::post('enrolments/{enrolment}/decide', [HouseholdApiController::class, 'decide'])->name('enrolments.decide');

// Household members (same controller for the web and the API).
Route::post('households/{household}/members', [HouseholdMemberController::class, 'store'])->name('households.members.store');
Route::put('households/{household}/members/{member}', [HouseholdMemberController::class, 'update'])->name('households.members.update');
Route::post('households/{household}/members/{member}/leave', [HouseholdMemberController::class, 'leave'])->name('households.members.leave');
Route::post('households/{household}/members/{member}/make-head', [HouseholdMemberController::class, 'makeHead'])->name('households.members.make-head');
Route::post('households/{household}/members/complete', [HouseholdMemberController::class, 'complete'])->name('households.members.complete');
Route::get('households/{household}/members', [HouseholdMemberController::class, 'index'])->name('households.members.index');
