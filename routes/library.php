<?php

use App\Http\Controllers\DocumentController;
use App\Http\Controllers\LibraryController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('library', [LibraryController::class, 'index'])->name('library.index');
    Route::get('library/add', [LibraryController::class, 'add'])->name('library.add');
    Route::post('library', [LibraryController::class, 'store'])->name('library.store');
    Route::get('library/preview', [LibraryController::class, 'preview'])->middleware('throttle:60,1')->name('library.preview');
    Route::post('library/browse', [LibraryController::class, 'addRanges'])->name('library.add-ranges');
    Route::delete('library/verses/{unit}', [LibraryController::class, 'destroyVerse'])->name('library.destroy-verse');

    Route::get('library/texts/new', [DocumentController::class, 'create'])->name('documents.create');
    Route::post('library/texts/split', [DocumentController::class, 'split'])->name('documents.split');
    Route::post('library/texts', [DocumentController::class, 'store'])->name('documents.store');
    Route::post('library/texts/starter', [DocumentController::class, 'storeStarter'])->name('documents.store-starter');
    Route::get('library/texts/{document}', [DocumentController::class, 'show'])->name('documents.show');
    Route::get('library/texts/{document}/edit', [DocumentController::class, 'edit'])->name('documents.edit');
    Route::patch('library/texts/{document}', [DocumentController::class, 'update'])->name('documents.update');
    Route::delete('library/texts/{document}', [DocumentController::class, 'destroy'])->name('documents.destroy');

    Route::get('library/{translation:code}/{bookNumber}/{chapter}', [LibraryController::class, 'chapter'])
        ->whereNumber(['bookNumber', 'chapter'])
        ->name('library.chapter');
    Route::delete('library/{translation:code}/{bookNumber}/{chapter}', [LibraryController::class, 'destroyChapter'])
        ->whereNumber(['bookNumber', 'chapter'])
        ->name('library.destroy-chapter');
});
