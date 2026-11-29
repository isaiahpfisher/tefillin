<?php

use App\Bible\Book;

test('the canon has 66 books, 1,189 chapters, and 31,102 verses', function () {
    $books = Book::cases();

    expect($books)->toHaveCount(66)
        ->and(array_sum(array_map(fn (Book $b) => $b->chapterCount(), $books)))->toBe(1189)
        ->and(array_sum(array_map(fn (Book $b) => $b->totalVerses(), $books)))->toBe(31102);
});

test('known chapters have the right number of verses', function (Book $book, int $chapter, int $verses) {
    expect($book->verseCount($chapter))->toBe($verses);
})->with([
    [Book::Genesis, 1, 31],
    [Book::Psalms, 23, 6],
    [Book::Psalms, 119, 176],
    [Book::John, 3, 36],
    [Book::Romans, 8, 39],
    [Book::Jude, 1, 25],
]);

test('asking for a chapter that does not exist throws', function () {
    Book::Romans->verseCount(17);
})->throws(OutOfRangeException::class, 'Romans has no chapter 17.');

test('books are found by name and common abbreviations', function (string $input, Book $expected) {
    expect(Book::find($input))->toBe($expected);
})->with([
    ['Romans', Book::Romans],
    ['Rom', Book::Romans],
    ['rom.', Book::Romans],
    ['Ps', Book::Psalms],
    ['Psalm', Book::Psalms],
    ['1 Cor', Book::FirstCorinthians],
    ['1Cor', Book::FirstCorinthians],
    ['I Cor.', Book::FirstCorinthians],
    ['First Corinthians', Book::FirstCorinthians],
    ['1st Corinthians', Book::FirstCorinthians],
    ['II Kings', Book::SecondKings],
    ['3 John', Book::ThirdJohn],
    ['III John', Book::ThirdJohn],
    ['Song of Songs', Book::SongOfSolomon],
    ['Phil', Book::Philippians],
    ['Phlm', Book::Philemon],
    ['Jud', Book::Jude],
    ['Judg', Book::Judges],
    ['Jon', Book::Jonah],
    ['Jn', Book::John],
    ['Isa', Book::Isaiah],
    ['Deuter', Book::Deuteronomy],
]);

test('unknown or ambiguous names are not found', function (string $input) {
    expect(Book::find($input))->toBeNull();
})->with(['', 'Hezekiah', 'Ma', 'Phi', '4 John']);

test('psalms use the singular with a chapter number', function () {
    expect(Book::Psalms->chapterLabel())->toBe('Psalm')
        ->and(Book::Romans->chapterLabel())->toBe('Romans');
});

test('single-chapter books are identified', function () {
    $single = array_filter(Book::cases(), fn (Book $b) => $b->isSingleChapter());

    expect(array_values($single))->toBe([Book::Obadiah, Book::Philemon, Book::SecondJohn, Book::ThirdJohn, Book::Jude]);
});

test('the Old Testament ends with Malachi', function () {
    expect(Book::Genesis->isOldTestament())->toBeTrue()
        ->and(Book::Malachi->isOldTestament())->toBeTrue()
        ->and(Book::Matthew->isOldTestament())->toBeFalse()
        ->and(count(array_filter(Book::cases(), fn (Book $book) => $book->isOldTestament())))->toBe(39);
});
