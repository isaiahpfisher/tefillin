<?php

use App\Bible\Book;
use App\Library\MissingUnitText;
use App\Library\UnitText;
use App\Models\Translation;
use App\Models\Unit;
use App\Models\User;
use App\Models\Verse;
use App\Services\Esv\EsvClient;
use App\Services\Esv\FakeEsvClient;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create();
});

function seedVerse(Translation $translation, Book $book, int $chapter, int $verse, string $text): void
{
    $row = new Verse;
    $row->forceFill(['translation_id' => $translation->id, 'book' => $book, 'chapter' => $chapter, 'verse' => $verse, 'text' => $text])->save();
}

test('local scripture text comes from the verses table', function () {
    $kjv = Translation::factory()->create(['code' => 'KJV']);
    seedVerse($kjv, Book::John, 11, 35, 'Jesus wept.');
    $unit = Unit::factory()->scripture(Book::John, 11, 35, $kjv)->for($this->user)->create();

    expect(app(UnitText::class)->for($unit))->toBe('Jesus wept.');
});

test('custom units use their own recitation text', function () {
    $unit = Unit::factory()->create(['recitation_text' => 'I believe in God the Father Almighty.']);

    expect(app(UnitText::class)->for($unit))->toBe('I believe in God the Father Almighty.');
});

test('ESV text is fetched from the ESV client and never written to the database', function () {
    $this->app->instance(EsvClient::class, new FakeEsvClient);
    $esv = Translation::esv();
    $unit = Unit::factory()->scripture(Book::Romans, 8, 28, $esv)->for($this->user)->create();

    $text = app(UnitText::class)->for($unit);

    expect($text)->toBe('Placeholder text for Romans chapter 8 verse 28.')
        ->and(Verse::count())->toBe(0)
        ->and($unit->fresh()->recitation_text)->toBeNull();
});

test('units are batched into one lookup per chapter', function () {
    $esv = Translation::esv();
    $client = new class extends FakeEsvClient
    {
        public array $requests = [];

        public function verses(string $book, int $chapter, int $from, int $to): array
        {
            $this->requests[] = "{$book} {$chapter}:{$from}-{$to}";

            return parent::verses($book, $chapter, $from, $to);
        }
    };
    $this->app->instance(EsvClient::class, $client);

    $units = collect([28, 29, 30])->map(fn (int $v) => Unit::factory()->scripture(Book::Romans, 8, $v, $esv)->for($this->user)->create())
        ->push(Unit::factory()->scripture(Book::Psalms, 23, 1, $esv)->for($this->user)->create());

    $texts = app(UnitText::class)->forUnits($units);

    expect($texts)->toHaveCount(4)
        ->and($client->requests)->toBe(['Romans 8:28-30', 'Psalms 23:1-1']);
});

test('a missing verse is an error, never empty text', function () {
    $kjv = Translation::factory()->create();
    $unit = Unit::factory()->scripture(Book::John, 3, 16, $kjv)->for($this->user)->create();

    app(UnitText::class)->for($unit);
})->throws(MissingUnitText::class, 'No text found for John 3:16.');
