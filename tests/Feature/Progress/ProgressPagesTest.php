<?php

use App\Bible\Book;
use App\Enums\Grade;
use App\Enums\Strictness;
use App\Library\AddScripture;
use App\Library\LibraryItems;
use App\Models\Attempt;
use App\Models\Passage;
use App\Models\ReviewState;
use App\Models\Translation;
use App\Models\Unit;
use App\Models\User;
use App\Progress\TroubleWords;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-11-11 18:00:00'); // Noon in Chicago, a Wednesday.
    $this->user = User::factory()->create(['timezone' => 'America/Chicago']);
    $this->kjv = Translation::factory()->create(['code' => 'KJV']);
    $this->verse = Unit::factory()->scripture(Book::John, 3, 16, $this->kjv)->for($this->user)->create();
    $this->actingAs($this->user);
});

/**
 * @param  list<array<string, mixed>>  $words
 */
function recordAttempt(Unit|Passage $item, string $on, array $overrides = [], array $words = []): Attempt
{
    return $item->attempts()->create([
        'user_id' => $item->user_id,
        'translation_id' => $item->translation_id,
        'strictness' => Strictness::Standard,
        'threshold' => 95,
        'accuracy' => 100.0,
        'grade' => Grade::Easy,
        'errors' => 0,
        'target_words' => 3,
        // Only the recitation itself has a transcript, not each verse within it.
        'transcript' => isset($overrides['parent_attempt_id']) ? null : 'what was said',
        'word_diffs' => $words,
        'practiced_on' => $on,
        ...$overrides,
    ]);
}

function diffWord(string $status, string $target, ?string $spoken = null, bool $counts = true): array
{
    return ['status' => $status, 'target_index' => 0, 'target' => $target, 'spoken' => $spoken, 'counts' => $counts, 'forgiveness' => null];
}

function scheduled(Unit|Passage $item, string $dueOn, int $interval = 1): void
{
    $item->reviewState()->save(new ReviewState([
        'user_id' => $item->user_id,
        'stability' => 1.0,
        'difficulty' => 5.0,
        'interval_days' => $interval,
        'last_reviewed_on' => '2026-01-01',
        'due_on' => $dueOn,
        'reviews' => 1,
    ]));
}

function progressProps(): array
{
    return test()->get(route('progress.index'))->assertOk()->viewData('page')['props'];
}

test('guests are redirected to log in', function () {
    auth()->logout();

    $this->get(route('progress.index'))->assertRedirect(route('login'));
    $this->get(route('history.unit', $this->verse))->assertRedirect(route('login'));
});

test('a new user has an empty but working page', function () {
    $props = progressProps();

    expect($props['memorized'])->toBe(0)
        ->and($props['total_units'])->toBe(1)
        ->and($props['streak'])->toBe(0)
        ->and($props['recent'])->toBe([])
        ->and($props['week'])->toHaveCount(7);
});

test('memorized means an interval over 21 days, among active units', function () {
    scheduled($this->verse, '2027-01-01', 22);

    $edge = Unit::factory()->scripture(Book::John, 3, 17, $this->kjv)->for($this->user)->create();
    scheduled($edge, '2027-01-01', 21);

    $archived = Unit::factory()->scripture(Book::John, 3, 18, $this->kjv)->for($this->user)->create(['archived_at' => now()]);
    scheduled($archived, '2027-01-01', 90);

    expect(progressProps()['memorized'])->toBe(1);
});

test('the streak counts consecutive days', function (array $days, int $expected) {
    foreach ($days as $day) {
        recordAttempt($this->verse, $day);
    }

    expect(progressProps()['streak'])->toBe($expected);
})->with([
    'today only' => [['2026-11-11'], 1],
    'through today' => [['2026-11-09', '2026-11-10', '2026-11-11'], 3],
    'through yesterday, today still open' => [['2026-11-09', '2026-11-10'], 2],
    'broken two days ago' => [['2026-11-09'], 0],
    'a gap ends it' => [['2026-11-07', '2026-11-08', '2026-11-10', '2026-11-11'], 2],
    'several in a day count once' => [['2026-11-11', '2026-11-11'], 1],
]);

test('the streak uses the practice day, which rolls over at 4 AM', function () {
    recordAttempt($this->verse, '2026-11-10');
    $this->travelTo('2026-11-12 08:30:00'); // 2:30 AM in Chicago, still November 11.

    expect(progressProps()['streak'])->toBe(1);
});

test('reviews this week put overdue items today and leave out what is later', function () {
    scheduled($this->verse, '2026-11-01');

    $passage = Passage::factory()->for($this->user)->create(['translation_id' => $this->kjv->id]);
    scheduled($passage, '2026-11-11');

    $tomorrow = Unit::factory()->scripture(Book::John, 3, 17, $this->kjv)->for($this->user)->create();
    scheduled($tomorrow, '2026-11-12');

    $later = Unit::factory()->scripture(Book::John, 3, 18, $this->kjv)->for($this->user)->create();
    scheduled($later, '2026-11-18');

    $archived = Unit::factory()->scripture(Book::John, 3, 19, $this->kjv)->for($this->user)->create(['archived_at' => now()]);
    scheduled($archived, '2026-11-11');

    $week = progressProps()['week'];

    expect($week[0])->toBe(['date' => '2026-11-11', 'count' => 2])
        ->and($week[1])->toBe(['date' => '2026-11-12', 'count' => 1])
        ->and($week[6]['date'])->toBe('2026-11-17')
        ->and(array_sum(array_column($week, 'count')))->toBe(3);
});

test('the calendar covers whole weeks, and a passage counts once', function () {
    $passage = Passage::factory()->for($this->user)->create(['translation_id' => $this->kjv->id]);
    $parent = recordAttempt($passage, '2026-11-11');
    recordAttempt($this->verse, '2026-11-11', ['parent_attempt_id' => $parent->id]);
    recordAttempt($this->verse, '2026-11-11');
    recordAttempt($this->verse, '2026-11-10');

    $days = collect(progressProps()['calendar'])->keyBy('date');

    expect($days)->toHaveCount(52 * 7)
        ->and($days->keys()->first())->toBe('2025-11-16')
        ->and($days['2026-11-11']['count'])->toBe(2)
        ->and($days['2026-11-10']['count'])->toBe(1)
        ->and($days['2026-11-09']['count'])->toBe(0)
        ->and($days['2026-11-14']['count'])->toBeNull();
});

test('deleting a passage does not turn its shared verses into recitations', function () {
    [$first, $second] = app(AddScripture::class)($this->user, $this->kjv, 'John 3:16-17; John 3:16-18')->passages;
    $parent = recordAttempt($first, '2026-11-11');

    foreach ($first->units as $unit) {
        recordAttempt($unit, '2026-11-11', ['parent_attempt_id' => $parent->id]);
    }

    app(LibraryItems::class)->delete($first);
    $props = progressProps();

    // The verses keep their history, and the day still counts as practiced.
    expect($second->units()->first()?->attempts()->count())->toBe(1)
        ->and($props['recent'])->toBe([])
        ->and(collect($props['calendar'])->firstWhere('date', '2026-11-11')['count'])->toBe(1);
});

test('a word in two verses counts once per recitation of their passage', function () {
    $passage = app(AddScripture::class)($this->user, $this->kjv, 'Ps 121:1-2')->passages[0];

    foreach (['2026-11-10', '2026-11-11'] as $day) {
        $parent = recordAttempt($passage, $day);

        foreach ($passage->units as $unit) {
            recordAttempt($unit, $day, ['parent_attempt_id' => $parent->id], [
                diffWord('correct', 'my', 'my', false),
                diffWord('substituted', 'cometh', 'comes'),
            ]);
        }
    }

    $this->get(route('history.passage', $passage))->assertInertia(fn (Assert $page) => $page
        ->has('trouble_words', 1)
        ->where('trouble_words.0.word', 'cometh')
        ->where('trouble_words.0.said', 'comes')
        ->where('trouble_words.0.attempts', 2));
});

test('recent recitations are newest first, without a passage\'s verses', function () {
    $passage = Passage::factory()->for($this->user)->create(['translation_id' => $this->kjv->id]);
    recordAttempt($this->verse, '2026-11-10');
    $parent = recordAttempt($passage, '2026-11-11');
    recordAttempt($this->verse, '2026-11-11', ['parent_attempt_id' => $parent->id]);

    $recent = progressProps()['recent'];

    expect($recent)->toHaveCount(2)
        ->and($recent[0]['kind'])->toBe('passage')
        ->and($recent[0]['label'])->toBe('Romans 8:28–39')
        ->and($recent[1]['label'])->toBe('John 3:16')
        ->and($recent[1]['item_id'])->toBe($this->verse->id);
});

test('another user\'s progress is not counted', function () {
    $other = User::factory()->create();
    $unit = Unit::factory()->scripture(Book::John, 3, 16, $this->kjv)->for($other)->create();
    recordAttempt($unit, '2026-11-11');
    scheduled($unit, '2026-11-11', 90);

    $props = progressProps();

    expect($props['streak'])->toBe(0)
        ->and($props['memorized'])->toBe(0)
        ->and($props['recent'])->toBe([])
        ->and($props['week'][0]['count'])->toBe(0);
});

test('a verse history shows attempts, newest first, and how to recite it', function () {
    recordAttempt($this->verse, '2026-11-10', ['accuracy' => 80.0, 'grade' => Grade::Again, 'errors' => 2, 'transcript' => 'what was said']);
    recordAttempt($this->verse, '2026-11-11');
    scheduled($this->verse, '2026-11-20');

    $this->get(route('history.unit', $this->verse))->assertInertia(fn (Assert $page) => $page
        ->component('progress/history')
        ->where('kind', 'unit')
        ->where('label', 'John 3:16')
        ->where('translation', 'KJV')
        ->where('next_due_on', '2026-11-20')
        ->where('recite.units', [$this->verse->id])
        ->where('attempts.0.practiced_on', '2026-11-11')
        ->where('attempts.1.grade', 'again')
        ->where('weakest', []));
});

test('a verse with no attempts still opens', function () {
    $this->get(route('history.unit', $this->verse))->assertInertia(fn (Assert $page) => $page
        ->where('attempts', [])
        ->where('next_due_on', null));
});

test('history belongs to its owner', function () {
    $other = User::factory()->create();
    $unit = Unit::factory()->scripture(Book::John, 3, 16, $this->kjv)->for($other)->create();
    $passage = Passage::factory()->for($other)->create();

    $this->get(route('history.unit', $unit))->assertNotFound();
    $this->get(route('history.passage', $passage))->assertNotFound();
});

test('a passage history shows its whole-run scores and weakest verses', function () {
    $strong = Unit::factory()->scripture(Book::John, 3, 17, $this->kjv)->for($this->user)->create();
    $weak = Unit::factory()->scripture(Book::John, 3, 18, $this->kjv)->for($this->user)->create();
    $passage = Passage::factory()->for($this->user)->create(['translation_id' => $this->kjv->id, 'book' => Book::John, 'chapter' => 3, 'start_verse' => 17, 'end_verse' => 18]);
    $passage->units()->sync([$strong->id => ['position' => 1], $weak->id => ['position' => 2]]);

    $parent = recordAttempt($passage, '2026-11-11', ['accuracy' => 90.0, 'grade' => Grade::Again]);
    recordAttempt($strong, '2026-11-11', ['parent_attempt_id' => $parent->id]);
    recordAttempt($weak, '2026-11-11', ['parent_attempt_id' => $parent->id, 'accuracy' => 70.0, 'grade' => Grade::Again]);

    $this->get(route('history.passage', $passage))->assertInertia(fn (Assert $page) => $page
        ->where('kind', 'passage')
        ->where('label', 'John 3:17–18')
        ->where('recite.passage', $passage->id)
        ->has('attempts', 1)
        ->where('attempts.0.accuracy', 90)
        ->has('weakest', 1)
        ->where('weakest.0.id', $weak->id)
        ->where('weakest.0.accuracy', 70));
});

test('trouble words are missed or swapped in at least two recitations', function () {
    $attempts = collect([
        (new Attempt)->forceFill(['id' => 1, 'word_diffs' => [diffWord('correct', 'have', 'have'), diffWord('substituted', 'everlasting', 'eternal'), diffWord('missing', 'life.')]]),
        (new Attempt)->forceFill(['id' => 2, 'word_diffs' => [diffWord('correct', 'have', 'have'), diffWord('substituted', 'Everlasting,', 'eternal'), diffWord('hinted', 'world')]]),
        (new Attempt)->forceFill(['id' => 3, 'word_diffs' => [diffWord('correct', 'have', 'have'), diffWord('substituted', 'everlasting', 'endless'), diffWord('missing', 'world')]]),
    ]);

    expect((new TroubleWords)->from($attempts))->toBe([
        ['word' => 'everlasting', 'attempts' => 3, 'said' => 'eternal'],
        ['word' => 'world', 'attempts' => 2, 'said' => null],
    ]);
});

test('forgiven differences and repeats within one recitation are not trouble', function () {
    $attempts = collect([
        (new Attempt)->forceFill(['id' => 4, 'word_diffs' => [diffWord('correct', 'a', 'a'), diffWord('missing', 'the', null, false), diffWord('missing', 'world'), diffWord('missing', 'world')]]),
        (new Attempt)->forceFill(['id' => 5, 'word_diffs' => [diffWord('correct', 'a', 'a'), diffWord('missing', 'the', null, false)]]),
    ]);

    expect((new TroubleWords)->from($attempts))->toBe([]);
});

test('a skipped or abandoned recitation says nothing about any one word', function () {
    $attempts = collect([
        (new Attempt)->forceFill(['id' => 6, 'word_diffs' => [diffWord('missing', 'world')]]),
        (new Attempt)->forceFill(['id' => 7, 'word_diffs' => [diffWord('missing', 'world')]]),
    ]);

    expect((new TroubleWords)->from($attempts))->toBe([]);
});
