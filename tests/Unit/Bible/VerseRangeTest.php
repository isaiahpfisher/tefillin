<?php

use App\Bible\Book;
use App\Bible\VerseRange;

test('verses of a chapter are labelled in runs', function (Book $book, int $chapter, array $verses, string $label) {
    expect(VerseRange::labelVerses($book, $chapter, $verses))->toBe($label);
})->with([
    'one verse' => [Book::Genesis, 1, [1], 'Genesis 1:1'],
    'a run' => [Book::Genesis, 1, [3, 1, 2], 'Genesis 1:1–3'],
    'runs with gaps' => [Book::Genesis, 1, [1, 3, 5, 6, 7], 'Genesis 1:1, 3, 5–7'],
    'repeats' => [Book::John, 3, [16, 16, 17], 'John 3:16–17'],
    'the whole chapter' => [Book::Psalms, 117, [1, 2], 'Psalm 117'],
    'a one-chapter book' => [Book::Jude, 1, [3, 5, 6], 'Jude 3, 5–6'],
]);
