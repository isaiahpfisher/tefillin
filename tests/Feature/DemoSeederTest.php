<?php

use App\Grading\Judge\RecitationJudge;
use App\Models\Attempt;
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
        // Otherwise pages are rendered by the dev server if it's running.
        'inertia.ssr.enabled' => false,
    ]);
    Http::preventStrayRequests();

    // It writes the verdicts itself, so Claude is never asked.
    $this->app->instance(RecitationJudge::class, new class implements RecitationJudge
    {
        public function judge(array $items, string|array $said): array
        {
            throw new LogicException('The demo asked Claude to grade a recitation.');
        }
    });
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
        'Westminster Shorter Catechism',
        'Psalm 1 (ESV)',
    ])->and(array_column($today, 'detail'))->toBe([
        'Questions 1–10 · 3 cards',
        '6 cards',
    ]);

    $progress = demoPage(route('progress.index'));

    expect($progress['streak'])->toBe(1)
        ->and($progress['total_units'])->toBe(6 + 107 + 3 + 6 + 24)
        ->and($progress['recitations'])->toBeGreaterThan(0);

    $library = demoPage(route('library.index'));

    expect($library['bible'])->toHaveCount(1)
        ->and($library['bible'][0]['code'])->toBe('KJV')
        ->and($library['bible'][0]['books'][0]['chapters'][0])->toMatchArray(['label' => 'Psalm 23', 'total' => 6, 'items' => 6, 'new' => 0, 'due' => 0])
        ->and(array_column($library['texts'], 'items', 'title'))->toBe([
            'Galatians 1 (ESV)' => 24,
            'Psalm 1 (ESV)' => 6,
            'The Apostles’ Creed' => 3,
            'Westminster Shorter Catechism' => 107,
        ])
        ->and(array_column($library['texts'], 'due', 'title'))->toBe([
            'Galatians 1 (ESV)' => 0,
            'Psalm 1 (ESV)' => 6,
            'The Apostles’ Creed' => 0,
            'Westminster Shorter Catechism' => 3,
        ]);
});

test('the ESV texts are labelled and recited straight through, even with ESV off', function () {
    config(['services.esv.enabled' => false]);
    $this->seed(DemoSeeder::class);

    foreach (['Psalm 1' => 6, 'Galatians 1' => 24] as $chapter => $verses) {
        $document = demoUser()->documents()->where('title', "{$chapter} (ESV)")->sole();

        expect($document->isEsv())->toBeTrue();

        $units = $document->units()->orderBy('position')->get();

        expect($units->pluck('prompt')->all())->toBe(array_map(fn (int $verse) => "{$chapter}:{$verse}", range(1, $verses)))
            ->and($units->every(fn (Unit $unit) => $unit->reviewState()->exists()))->toBeTrue();

        $recite = demoPage(route('recitations.create', ['units' => $units->pluck('id')->all()]));

        expect($recite['cards'])->toBe([])
            ->and($recite['is_esv'])->toBeTrue()
            ->and($recite['translation'])->toBe('ESV')
            ->and($recite['title'])->toBe($chapter)
            ->and($recite['count'])->toBe($verses);
    }
});

test('Psalm 1 is memorized and Galatians 1 is improving', function (string $title, int $attempts, string $verse, string $word, string $said, int $times) {
    $this->seed(DemoSeeder::class);

    $document = demoUser()->documents()->where('title', $title)->sole();

    // Every verse has its own history and schedule.
    foreach ($document->units()->get() as $unit) {
        expect($unit->attempts()->count())->toBe($attempts)
            ->and($unit->reviewState?->due_on)->toBeGreaterThanOrEqual(demoUser()->today()->date);
    }

    $latest = $document->units()->get()->map(fn (Unit $unit) => $unit->attempts()->latest('id')->value('accuracy'));

    if ($title === 'Psalm 1 (ESV)') {
        expect($latest->unique()->all())->toBe([100.0]);
    } else {
        expect($latest->min())->toBeLessThan(100)
            ->and($latest->min())->toBeGreaterThan(90);
    }

    $unit = $document->units()->where('prompt', $verse)->sole();

    expect(collect(demoPage(route('history.unit', $unit))['trouble_words'])->firstWhere('word', $word))
        ->toMatchArray(['said' => $said, 'attempts' => $times]);
})->with([
    'Psalm 1' => ['Psalm 1 (ESV)', 7, 'Psalm 1:1', 'scoffers', 'mockers', 5],
    'Galatians 1' => ['Galatians 1 (ESV)', 9, 'Galatians 1:8', 'accursed', 'cursed', 8],
]);

test('the example results show mistakes, forgiven differences and a hint', function () {
    $this->seed(DemoSeeder::class);

    $results = demoPage(route('recitations.show', RecitationSession::sole()));
    $notes = collect($results['units'])->flatMap(fn (array $unit) => $unit['notes']);

    expect($results['title'])->toBe('The Apostles’ Creed')
        ->and($results['units'])->toHaveCount(3)
        ->and($results['grade'])->toBe('hard')
        ->and(array_column($results['units'], 'skipped'))->toBe([false, false, false])
        ->and($notes->where('counts', true)->pluck('kind')->all())->toBe(['missed', 'changed', 'changed'])
        ->and($notes->where('counts', true)->pluck('said')->all())->toBe(['', 'dead, buried', 'community of saints'])
        ->and($notes->where('counts', false)->pluck('reference')->all())->toBe(['quick'])
        ->and(collect($results['units'])->pluck('hinted')->flatten()->all())->toBe(['Mary,'])
        ->and($results['units'][0]['score'])->toEqual(100)
        ->and($results['units'][1]['score'])->toBeLessThan(100 - 2 * 3)
        ->and($results['next']['title'])->toBe('Westminster Shorter Catechism');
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
