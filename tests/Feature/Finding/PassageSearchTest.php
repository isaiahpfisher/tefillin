<?php

use App\Bible\Book;
use App\Enums\TextSource;
use App\Finding\FakeVerseFinder;
use App\Finding\FindingFailed;
use App\Finding\PassageSearch;
use App\Finding\VerseFinder;
use App\Models\Translation;
use App\Models\Unit;
use App\Models\User;
use App\Models\Verse;
use App\Services\Esv\EsvClient;
use App\Services\Esv\EsvRequestFailed;
use App\Services\Esv\FakeEsvClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->kjv = Translation::factory()->create(['code' => 'KJV']);
    $this->finder = app(VerseFinder::class);
    $this->search = fn (string $request = 'armor of God', ?Translation $translation = null) => app(PassageSearch::class)->for($this->user, $request, $translation ?? $this->kjv);

    foreach (range(1, 24) as $verse) {
        Verse::forceCreate(['translation_id' => $this->kjv->id, 'book' => Book::Ephesians, 'chapter' => 6, 'verse' => $verse, 'text' => "Ephesians six {$verse}."]);
    }

    foreach ([[7, 24], [7, 25], [8, 1], [8, 2]] as [$chapter, $verse]) {
        Verse::forceCreate(['translation_id' => $this->kjv->id, 'book' => Book::Romans, 'chapter' => $chapter, 'verse' => $verse, 'text' => "Romans {$chapter} {$verse}."]);
    }
});

/**
 * @param  list<string>  $references
 */
function suggest(FakeVerseFinder $finder, array $references, string $message = ''): void
{
    $finder->push(['passages' => array_map(fn (string $reference) => ['reference' => $reference, 'why' => "Why {$reference}"], $references), 'message' => $message]);
}

test('a suggestion comes with its text from our verses', function () {
    suggest($this->finder, ['Eph 6:10-12']);

    $result = ($this->search)();

    expect($result['status'])->toBe('found')
        ->and($result['passages'])->toBe([[
            'label' => 'Ephesians 6:10–12',
            'why' => 'Why Eph 6:10-12',
            'ranges' => [['book' => Book::Ephesians->value, 'chapter' => 6, 'from' => 10, 'to' => 12]],
            'verses' => [
                ['chapter' => 6, 'number' => 10, 'text' => 'Ephesians six 10.'],
                ['chapter' => 6, 'number' => 11, 'text' => 'Ephesians six 11.'],
                ['chapter' => 6, 'number' => 12, 'text' => 'Ephesians six 12.'],
            ],
            'verse_count' => 3,
            'in_library' => false,
        ]]);
});

test('references that don’t parse, are too long, or overlap one before are dropped', function () {
    suggest($this->finder, ['Hezekiah 3:1', 'Eph 6:99', 'Psalm 119', 'Eph 6:10-18', 'Eph 6:18-20', 'Eph 6:10-18', 'Eph 6:1']);

    expect(array_column(($this->search)()['passages'], 'label'))->toBe(['Ephesians 6:10–18', 'Ephesians 6:1']);
});

test('at most six passages are kept', function () {
    suggest($this->finder, array_map(fn (int $verse) => "Eph 6:{$verse}", range(1, 8)));

    expect(($this->search)()['passages'])->toHaveCount(PassageSearch::MAX_PASSAGES);
});

test('a passage across chapters is labelled as one', function () {
    suggest($this->finder, ['Rom 7:24–8:2']);

    $passage = ($this->search)()['passages'][0];

    expect($passage['label'])->toBe('Romans 7:24–8:2')
        ->and($passage['verse_count'])->toBe(4)
        ->and(array_column($passage['verses'], 'number'))->toBe([24, 25, 1, 2]);
});

test('a passage already in the library says so', function () {
    foreach ([1, 2] as $verse) {
        Unit::factory()->scripture(Book::Ephesians, 6, $verse, $this->kjv)->for($this->user)->create();
    }

    suggest($this->finder, ['Eph 6:1-2', 'Eph 6:3-4']);

    expect(array_column(($this->search)()['passages'], 'in_library'))->toBe([true, false]);
});

test('nothing usable gives Claude’s message, or a default', function () {
    suggest($this->finder, [], 'Try a topic.');
    suggest($this->finder, ['Hezekiah 3:1']);

    expect(($this->search)('poem'))->toBe(['status' => 'none', 'message' => 'Try a topic.', 'passages' => []])
        ->and(($this->search)('other')['message'])->toBe('No passages found for that. Try a reference like Ephesians 6.');
});

test('a failure is reported, not cached', function () {
    $this->finder->push(new FindingFailed('down'));
    suggest($this->finder, ['Eph 6:1']);

    expect(($this->search)()['status'])->toBe('failed')
        ->and(($this->search)()['status'])->toBe('found');
});

test('the same search is answered from the cache, whatever its case and spacing', function () {
    suggest($this->finder, ['Eph 6:1']);

    ($this->search)('Armor of God');
    $again = ($this->search)("  armor   of\ngod ");

    expect($this->finder->calls)->toBe(['Armor of God'])
        ->and($again['passages'][0]['label'])->toBe('Ephesians 6:1');
});

test('searches are limited per hour, but cached ones are free', function () {
    foreach (range(1, PassageSearch::PER_HOUR) as $i) {
        expect(($this->search)("armor {$i}")['status'])->toBe('found');
    }

    expect(($this->search)('armor again')['status'])->toBe('limited')
        ->and(($this->search)('armor 1')['status'])->toBe('found')
        ->and($this->finder->calls)->toHaveCount(PassageSearch::PER_HOUR);
});

test('ESV text is fetched for the preview, and only the references are cached', function () {
    config(['services.esv.enabled' => true]);
    $esv = Translation::factory()->create(['code' => 'ESV', 'source' => TextSource::Esv]);
    $this->app->instance(EsvClient::class, new FakeEsvClient);
    suggest($this->finder, ['Matt 17:20-22']);

    $passage = ($this->search)('faith', $esv)['passages'][0];
    $cached = Cache::get('find-verses:'.hash('sha256', 'faith'));

    // The ESV leaves out Matthew 17:21.
    expect(array_column($passage['verses'], 'number'))->toBe([20, 22])
        ->and($passage['verse_count'])->toBe(2)
        ->and($passage['verses'][0]['text'])->toBe('Placeholder text for Matthew chapter 17 verse 20.')
        ->and($cached)->toBe(['passages' => [['reference' => 'Matt 17:20-22', 'why' => 'Why Matt 17:20-22']], 'message' => ''])
        ->and(json_encode($cached))->not->toContain('Placeholder');
});

test('when ESV text can’t be fetched, the passage can still be added', function () {
    $esv = Translation::factory()->create(['code' => 'ESV', 'source' => TextSource::Esv]);
    $this->mock(EsvClient::class)->shouldReceive('verses')->andThrow(new EsvRequestFailed('down'));
    suggest($this->finder, ['John 3:16']);

    $passage = ($this->search)('so loved', $esv)['passages'][0];

    expect($passage['verses'])->toBeNull()
        ->and($passage['ranges'])->toHaveCount(1);
});
