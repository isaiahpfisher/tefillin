<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ProgressController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');
Route::inertia('privacy', 'privacy')->name('privacy');
Route::inertia('copyright', 'copyright')->name('copyright');

Route::middleware('auth')->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
    Route::get('progress', [ProgressController::class, 'index'])->name('progress.index');
    Route::get('progress/units/{unit}', [ProgressController::class, 'unit'])->name('history.unit');
});

require __DIR__.'/learn.php';
require __DIR__.'/library.php';
require __DIR__.'/recitation.php';
require __DIR__.'/settings.php';
