<?php

use App\Bible\BibleImporter;
use App\Bible\Book;
use App\Enums\TextSource;
use App\Models\Translation;
use App\Models\Verse;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function writeBibleFixture(array $books): string
{
    $path = tempnam(sys_get_temp_dir(), 'bible').'.json';
    file_put_contents($path, json_encode($books));

    return $path;
}

test('the bundled KJV imports completely', function () {
    $count = app(BibleImporter::class)->import('KJV', 'King James Version', database_path('data/kjv.json.gz'));

    $kjv = Translation::where('code', 'KJV')->sole();
    $john316 = Verse::where(['translation_id' => $kjv->id, 'book' => Book::John, 'chapter' => 3, 'verse' => 16])->sole();

    expect($count)->toBe(31102)
        ->and($kjv->verses()->count())->toBe(31102)
        ->and($kjv->source)->toBe(TextSource::Local)
        ->and($john316->text)->toStartWith('For God so loved the world');
});

test('re-importing replaces the verses instead of duplicating them', function () {
    $importer = app(BibleImporter::class);

    $importer->import('KJV', 'King James Version', database_path('data/kjv.json.gz'));
    $importer->import('kjv', 'King James Version', database_path('data/kjv.json.gz'));

    expect(Translation::count())->toBe(1)
        ->and(Verse::count())->toBe(31102);
});

test('ESV text can never be imported', function () {
    app(BibleImporter::class)->import('esv', 'English Standard Version', database_path('data/kjv.json.gz'));
})->throws(RuntimeException::class, 'ESV text must never be stored');

test('files with the wrong number of books are rejected', function () {
    $path = writeBibleFixture([['name' => 'Genesis', 'chapters' => [['In the beginning.']]]]);

    app(BibleImporter::class)->import('TST', 'Test', $path);
})->throws(RuntimeException::class, 'all 66 books');

test('files that do not match the versification are rejected without writing anything', function () {
    $books = array_map(fn (Book $book) => [
        'name' => $book->label(),
        'chapters' => array_map(
            fn (int $chapter) => array_fill(0, $book->verseCount($chapter), 'text'),
            range(1, $book->chapterCount()),
        ),
    ], Book::cases());

    array_pop($books[Book::Romans->value - 1]['chapters'][7]); // Romans 8 loses a verse.

    expect(fn () => app(BibleImporter::class)->import('TST', 'Test', writeBibleFixture($books)))
        ->toThrow(RuntimeException::class, 'Romans 8: expected 39 verses.');

    expect(Translation::count())->toBe(0)
        ->and(Verse::count())->toBe(0);
});

test('the bible:import command reports success and failure', function () {
    $this->artisan('bible:import', ['code' => 'KJV', 'file' => database_path('data/kjv.json.gz'), '--name' => 'King James Version'])
        ->expectsOutput('Imported 31102 verses into KJV.')
        ->assertSuccessful();

    $this->artisan('bible:import', ['code' => 'XYZ', 'file' => '/nonexistent.json'])
        ->expectsOutput('Cannot read /nonexistent.json.')
        ->assertFailed();
});
