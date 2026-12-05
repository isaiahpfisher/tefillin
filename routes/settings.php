<?php

use App\Http\Controllers\Settings\PracticeController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\RaycastController;
use App\Http\Controllers\Settings\SecurityController;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('settings/practice', [PracticeController::class, 'edit'])->name('practice.edit');
    Route::patch('settings/practice', [PracticeController::class, 'update'])->name('practice.update');

    Route::get('settings/security', [SecurityController::class, 'edit'])
        ->middleware(RequirePassword::class)
        ->name('security.edit');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::get('settings/raycast', [RaycastController::class, 'edit'])
        ->middleware(RequirePassword::class)
        ->name('raycast.edit');
    Route::post('settings/raycast', [RaycastController::class, 'store'])->middleware('throttle:6,1')->name('raycast.store');
    Route::delete('settings/raycast', [RaycastController::class, 'destroy'])->name('raycast.destroy');

    Route::inertia('settings/appearance', 'settings/appearance')->name('appearance.edit');
});
