<?php

use App\Http\Controllers\RecitationController;
use App\Models\RecitationSession;
use Illuminate\Support\Facades\Route;

Route::bind('session', function (string $id) {
    // Someone else's session looks the same as one that doesn't exist.
    return RecitationSession::where('user_id', auth()->id())->findOrFail($id);
});

Route::middleware('auth')->prefix('recitations')->name('recitations.')->group(function () {
    Route::get('new', [RecitationController::class, 'create'])->name('create');
    Route::get('{session}', [RecitationController::class, 'show'])->name('show');
    Route::post('/', [RecitationController::class, 'store'])->middleware('throttle:recitation')->name('store');
    Route::post('{session}/hint', [RecitationController::class, 'hint'])->middleware('throttle:recitation')->name('hint');
    Route::post('{session}/stream', [RecitationController::class, 'stream'])->middleware('throttle:recitation')->name('stream');
    Route::post('{session}/live', [RecitationController::class, 'live'])->middleware('throttle:recitation-live')->name('live');
    Route::post('{session}/answers/{card}', [RecitationController::class, 'answer'])->whereNumber('card')->middleware('throttle:recitation-answers')->name('answer');
    Route::post('{session}/finish', [RecitationController::class, 'finish'])->middleware('throttle:recitation')->name('finish');
});
