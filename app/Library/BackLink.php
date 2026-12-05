<?php

namespace App\Library;

use App\Bible\VerseRange;
use App\Models\Unit;

/**
 * Where a recitation or learning page came from in the library, to go back to.
 */
final class BackLink
{
    /**
     * @return array{label: string, url: string}
     */
    public static function for(Unit $unit): array
    {
        if ($unit->isScripture() && $unit->book !== null && $unit->translation !== null) {
            return [
                'label' => VerseRange::labelVerses($unit->book, (int) $unit->chapter, Unit::active()->where([
                    'user_id' => $unit->user_id,
                    'translation_id' => $unit->translation_id,
                    'book' => $unit->book->value,
                    'chapter' => $unit->chapter,
                ])->pluck('verse')->map(intval(...))),
                'url' => route('library.chapter', ['translation' => $unit->translation->code, 'bookNumber' => $unit->book->value, 'chapter' => $unit->chapter]),
            ];
        }

        $document = $unit->section?->document;

        return $document === null
            ? ['label' => 'Library', 'url' => route('library.index')]
            : ['label' => $document->title, 'url' => route('documents.show', $document)];
    }
}
