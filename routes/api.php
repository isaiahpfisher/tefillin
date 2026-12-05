<?php

use App\Http\Controllers\Api\DocumentController;
use App\Http\Controllers\Api\LibraryController;
use App\Http\Controllers\Api\RecitationController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
 * For the Raycast extension, signed in with a token from Settings › Raycast.
 * The web app's controllers (subclassed in Api\), so the rules are the same:
 * during a recitation, nothing here returns the target text (§1.4).
 */
Route::middleware('auth:sanctum')->name('api.')->group(function () {
    Route::middleware('throttle:120,1')->group(function () {
        Route::get('user', fn (Request $request) => ['name' => $request->user()->name])->name('user');

        Route::get('library', [LibraryController::class, 'index'])->name('library.index');
        Route::get('library/texts/{document}', [DocumentController::class, 'show'])->name('documents.show');
        Route::get('library/{translation:code}/{bookNumber}/{chapter}', [LibraryController::class, 'chapter'])
            ->whereNumber(['bookNumber', 'chapter'])
            ->name('library.chapter');

        Route::get('recitations/new', [RecitationController::class, 'create'])->name('recitations.create');
    });

    Route::prefix('recitations')->name('recitations.')->group(function () {
        Route::post('/', [RecitationController::class, 'store'])->middleware('throttle:recitation')->name('store');
        Route::post('{session}/hint', [RecitationController::class, 'hint'])->middleware('throttle:recitation')->name('hint');
        Route::post('{session}/stream', [RecitationController::class, 'stream'])->middleware('throttle:recitation')->name('stream');
        Route::post('{session}/live', [RecitationController::class, 'live'])->middleware('throttle:recitation-live')->name('live');
        Route::post('{session}/answers/{card}', [RecitationController::class, 'answer'])->whereNumber('card')->middleware('throttle:recitation-answers')->name('answer');
        Route::post('{session}/finish', [RecitationController::class, 'finish'])->middleware('throttle:recitation')->name('finish');
    });
});
