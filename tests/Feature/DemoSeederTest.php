<?php

use App\Models\Attempt;
use App\Models\Passage;
use App\Models\RecitationSession;
use App\Models\Translation;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    // Even set up for real services, it must never use one.
    config([
        'services.whisper.driver' => 'whisperai',
        'services.whisper.key' => 'wai_test',
        'services.meaning.driver' => 'http',
        // Otherwise pages are rendered by the dev server if it's running.
        'inertia.ssr.enabled' => false,
    ]);
    Http::preventStrayRequests();
});

function demoUser(): User
{
    return User::where('email', DemoSeeder::EMAIL)->sole();
}

/**
 * @return array<string, mixed>
 */
function demoPage(string $url): array
{
    return test()->actingAs(demoUser())->get($url)->assertOk()->viewData('page')['props'];
}

test('the demo tells its story on every page', function () {
    $this->seed(DemoSeeder::class);

    $today = demoPage(route('dashboard'))['items'];

    expect(array_column($today, 'title'))->toBe([
        'Recite all of Psalm 1',
        'What is the chief end of man? + 2 more',
    ]);

    $progress = demoPage(route('progress.index'));

    expect($progress['streak'])->toBe(1)
        ->and(demoUser()->units()->whereNotNull('translation_id')->exists())->toBeFalse()
        ->and(demoUser()->passages()->whereNotNull('translation_id')->exists())->toBeFalse();

    $library = demoPage(route('library.index'));

    expect($library['collections'])->toHaveCount(1)
        ->and(array_column($library['documents'], 'items', 'title'))->toBe([
            'Galatians 1' => 24,
            'Psalm 1' => 6,
            'The Apostles’ Creed' => 3,
            'Westminster Shorter Catechism' => 6,
        ])
        ->and($library['archived'])->toBe([]);
});

test('the ESV texts are recited straight through, with ESV off', function () {
    config(['services.esv.enabled' => false]);
    $this->seed(DemoSeeder::class);

    foreach (['Psalm 1' => 6, 'Galatians 1' => 24] as $chapter => $verses) {
        $document = demoUser()->documents()->where('title', $chapter)->sole();
        $passage = Passage::whereIn('section_id', $document->sections()->select('id'))->sole();

        expect($document->units()->pluck('prompt')->all())->toBe(array_map(fn (int $verse) => "{$chapter}:{$verse}", range(1, $verses)))
            ->and($passage->units()->count())->toBe($verses)
            ->and($passage->reviewState()->exists())->toBeTrue();

        $recite = demoPage(route('recitations.create', ['passage' => $passage->id]));

        expect($recite['cards'])->toBe([]);
    }
});

test('Psalm 1 is memorized and Galatians 1 is improving', function (string $title, int $attempts, string $word, string $said, int $times) {
    $this->seed(DemoSeeder::class);

    $document = demoUser()->documents()->where('title', $title)->sole();
    $passage = Passage::whereIn('section_id', $document->sections()->select('id'))->sole();
    $scores = $passage->attempts()->orderBy('id')->pluck('accuracy');

    expect($scores)->toHaveCount($attempts)
        ->and($scores->all())->toBe($scores->sort()->values()->all())
        ->and($scores->first())->toBeLessThan(60)
        ->and($scores->last())->toBeGreaterThan(95);

    if ($title === 'Psalm 1') {
        expect($scores->last())->toBe(100.0);
    } else {
        expect($scores->last())->toBeLessThan(100);
    }

    // Every verse has its own history too.
    foreach ($document->units()->get() as $unit) {
        expect($unit->attempts()->exists())->toBeTrue()
            ->and($unit->reviewState?->due_on)->toBeGreaterThan(demoUser()->today()->date);
    }

    expect(collect(demoPage(route('history.passage', $passage))['trouble_words'])->firstWhere('word', $word))
        ->toMatchArray(['said' => $said, 'attempts' => $times]);
})->with([
    'Psalm 1' => ['Psalm 1', 7, 'scoffers', 'mockers;', 5],
    'Galatians 1' => ['Galatians 1', 9, 'accursed', 'cursed.', 8],
]);

test('the example results show every kind of mark', function () {
    $this->seed(DemoSeeder::class);

    $results = demoPage(route('recitations.show', RecitationSession::sole()));
    $words = collect($results['passage']['words']);

    expect($words->where('counts', true)->pluck('status')->unique()->sort()->values()->all())
        ->toBe(['hinted', 'inserted', 'missing', 'substituted'])
        ->and($words->where('forgiveness', 'function_word'))->not->toBeEmpty()
        ->and($results['next']['title'])->toBe('Recite all of Psalm 1');
});

test('nothing happens in the future, whatever the time of day', function (string $time) {
    $this->travelTo($time);
    $this->seed(DemoSeeder::class);

    expect(Attempt::where('created_at', '>', now())->exists())->toBeFalse()
        ->and(demoPage(route('dashboard'))['items'])->toHaveCount(2)
        ->and(demoPage(route('progress.index'))['streak'])->toBe(1);
})->with([
    'just after the day starts' => '2027-03-14 09:05:00',
    'after midnight' => '2027-01-01 07:30:00',
    'after the clocks change' => '2027-11-07 18:00:00',
]);

test('running it again resets only the demo account', function () {
    $this->seed(DemoSeeder::class);

    $other = User::factory()->create(['timezone' => 'America/New_York']);
    Unit::factory()->for($other)->create(['translation_id' => Translation::where('code', 'KJV')->sole()->id, 'book' => 1, 'chapter' => 1, 'verse' => 1]);

    $id = demoUser()->id;
    $attempts = Attempt::count();
    demoUser()->units()->update(['archived_at' => now()]);

    $this->seed(DemoSeeder::class);

    expect(demoUser()->id)->toBe($id)
        ->and(demoUser()->timezone)->toBe('America/New_York')
        ->and(Attempt::count())->toBe($attempts)
        ->and(demoPage(route('dashboard'))['items'])->toHaveCount(2)
        ->and($other->units()->count())->toBe(1);
});

test('seeding the database includes the demo', function () {
    $this->seed();

    expect(demoUser()->email)->toBe('demo@tefillin.test')
        ->and(demoPage(route('dashboard'))['items'])->toHaveCount(2);
});

test('it never replaces an account it did not make', function () {
    $owner = User::factory()->create(['email' => DemoSeeder::EMAIL, 'name' => 'Someone Else']);
    $unit = Unit::factory()->for($owner)->create();

    expect(fn () => app(DemoSeeder::class)->run())->toThrow(RuntimeException::class, 'Nothing was changed');

    expect(demoUser()->is($owner))->toBeTrue()
        ->and(demoUser()->name)->toBe('Someone Else')
        ->and($owner->units()->sole()->is($unit))->toBeTrue()
        ->and(Translation::where('code', 'KJV')->exists())->toBeFalse()
        ->and(Attempt::count())->toBe(0);
});

test('it refuses to run in production', function () {
    app()->detectEnvironment(fn () => 'production');

    expect(fn () => app(DemoSeeder::class)->run())->toThrow(RuntimeException::class, 'public password');
    expect(User::count())->toBe(0);
});
