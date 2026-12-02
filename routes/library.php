<?php

use App\Http\Controllers\BuiltInTextController;
use App\Http\Controllers\CollectionController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\LibraryController;
use App\Http\Controllers\LibraryItemController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('library', [LibraryController::class, 'index'])->name('library.index');
    Route::post('library', [LibraryController::class, 'store'])->name('library.store');
    Route::get('library/browse', [LibraryController::class, 'browse'])->name('library.browse');
    Route::post('library/browse', [LibraryController::class, 'addRanges'])->name('library.add-ranges');
    Route::get('library/texts', [BuiltInTextController::class, 'index'])->name('built-in-texts.index');
    Route::post('library/texts', [BuiltInTextController::class, 'store'])->name('built-in-texts.store');
    Route::get('library/documents/create', [DocumentController::class, 'create'])->name('documents.create');
    Route::post('library/documents/split', [DocumentController::class, 'split'])->name('documents.split');
    Route::post('library/documents', [DocumentController::class, 'store'])->name('documents.store');
    Route::get('library/documents/{document}', [DocumentController::class, 'show'])->name('documents.show');
    Route::get('library/documents/{document}/edit', [DocumentController::class, 'edit'])->name('documents.edit');
    Route::patch('library/documents/{document}', [DocumentController::class, 'update'])->name('documents.update');
    Route::post('library/collections', [CollectionController::class, 'store'])->name('collections.store');
    Route::get('library/collections/{collection}', [CollectionController::class, 'show'])->name('collections.show');
    Route::patch('library/collections/{collection}', [CollectionController::class, 'update'])->name('collections.update');
    Route::delete('library/collections/{collection}', [CollectionController::class, 'destroy'])->name('collections.destroy');
    Route::post('library/collections/{collection}/scripture', [CollectionController::class, 'addScripture'])->name('collections.add-scripture');
    Route::post('library/collections/{collection}/documents', [CollectionController::class, 'addDocument'])->name('collections.add-document');
    Route::delete('library/collections/{collection}/items/{type}/{id}', [CollectionController::class, 'removeItem'])
        ->whereIn('type', ['unit', 'passage', 'document'])
        ->whereNumber('id')
        ->name('collections.remove-item');
    Route::prefix('library/items/{type}/{id}')
        ->whereIn('type', ['unit', 'passage', 'document'])
        ->whereNumber('id')
        ->name('library-items.')
        ->group(function () {
            Route::post('archive', [LibraryItemController::class, 'archive'])->name('archive');
            Route::post('restore', [LibraryItemController::class, 'restore'])->name('restore');
            Route::delete('/', [LibraryItemController::class, 'destroy'])->name('destroy');
        });
    Route::get('library/{translation:code}/{bookNumber}/{chapter}', [LibraryController::class, 'chapter'])
        ->whereNumber(['bookNumber', 'chapter'])
        ->name('library.chapter');
});
