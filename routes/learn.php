<?php

use App\Http\Controllers\LearnController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('learn')->name('learn.')->group(function () {
    Route::get('/', [LearnController::class, 'show'])->name('show');
    Route::post('stream', [LearnController::class, 'stream'])->middleware('throttle:recitation')->name('stream');
});
