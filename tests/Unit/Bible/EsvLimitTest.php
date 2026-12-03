<?php

use App\Bible\Book;
use App\Bible\EsvLimit;
use App\Bible\VerseRange;

test('the limit is half the book, capped at 500 verses', function (Book $book, int $max) {
    expect(EsvLimit::maxVerses($book))->toBe($max);
})->with([
    'large book hits the 500 cap' => [Book::Psalms, 500],
    'Romans (433 verses) allows 216' => [Book::Romans, 216],
    'Ruth (85 verses, four chapters) allows 42' => [Book::Ruth, 42],
    'a one-chapter book is exempt: Jude allows all 25' => [Book::Jude, 25],
    'a two-chapter book is exempt: Haggai allows all 38' => [Book::Haggai, 38],
]);

test('typical passages are allowed', function () {
    expect(EsvLimit::allows(VerseRange::wholeChapter(Book::Romans, 8)))->toBeTrue()
        ->and(EsvLimit::allows(VerseRange::wholeChapter(Book::Psalms, 119)))->toBeTrue();
});

test('whole short books are allowed, as Crossway exempts them', function () {
    expect(EsvLimit::allows(VerseRange::wholeChapter(Book::Jude, 1)))->toBeTrue()
        ->and(EsvLimit::allows(VerseRange::wholeChapter(Book::Philemon, 1)))->toBeTrue()
        ->and(EsvLimit::allows(VerseRange::wholeChapter(Book::Haggai, 2)))->toBeTrue();
});

test('every whole chapter of the Bible is within the limit', function () {
    foreach (Book::cases() as $book) {
        foreach (range(1, $book->chapterCount()) as $chapter) {
            expect(EsvLimit::allows(VerseRange::wholeChapter($book, $chapter)))->toBeTrue("{$book->label()} {$chapter}");
        }
    }
});
