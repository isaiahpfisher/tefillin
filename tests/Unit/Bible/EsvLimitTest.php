<?php

use App\Bible\Book;
use App\Bible\EsvLimit;
use App\Bible\VerseRange;

test('the limit is half the book, capped at 500 verses', function (Book $book, int $max) {
    expect(EsvLimit::maxVerses($book))->toBe($max);
})->with([
    'large book hits the 500 cap' => [Book::Psalms, 500],
    'Romans (433 verses) allows 216' => [Book::Romans, 216],
    'Jude (25 verses) allows 12' => [Book::Jude, 12],
    '2 John (13 verses) allows 6' => [Book::SecondJohn, 6],
]);

test('typical passages are allowed', function () {
    expect(EsvLimit::allows(VerseRange::wholeChapter(Book::Romans, 8)))->toBeTrue()
        ->and(EsvLimit::allows(VerseRange::wholeChapter(Book::Psalms, 119)))->toBeTrue()
        ->and(EsvLimit::allows(new VerseRange(Book::Jude, 1, 24, 25)))->toBeTrue()
        ->and(EsvLimit::violation(VerseRange::wholeChapter(Book::Psalms, 23)))->toBeNull();
});

test('whole short books exceed half the book', function () {
    $jude = VerseRange::wholeChapter(Book::Jude, 1);

    expect(EsvLimit::allows($jude))->toBeFalse()
        ->and(EsvLimit::violation($jude))->toBe('Jude is 25 verses. ESV passages can be at most 12 verses (half of Jude).');
});

test('the boundary is inclusive', function () {
    expect(EsvLimit::allows(new VerseRange(Book::Jude, 1, 1, 12)))->toBeTrue()
        ->and(EsvLimit::allows(new VerseRange(Book::Jude, 1, 1, 13)))->toBeFalse();
});
