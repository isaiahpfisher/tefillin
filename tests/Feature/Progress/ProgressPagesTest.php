<?php

use App\Bible\Book;
use App\Enums\Grade;
use App\Models\Attempt;
use App\Models\Document;
use App\Models\ReviewState;
use App\Models\Section;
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
 * @param  list<array<string, mixed>>  $notes
 */
function recordAttempt(Unit $item, string $on, array $overrides = [], array $notes = []): Attempt
{
    return $item->attempts()->create([
        'user_id' => $item->user_id,
        'translation_id' => $item->translation_id,
        'threshold' => 85,
        'accuracy' => 100.0,
        'grade' => Grade::Easy,
        'transcript' => 'what was said',
        'target_text' => 'For God so loved the world',
        'summary' => 'Word for word.',
        'notes' => $notes,
        'hinted' => [],
        'practiced_on' => $on,
        ...$overrides,
    ]);
}

/**
 * @return array{kind: string, reference: string, context: string, said: string, counts: bool, note: string}
 */
function note(string $kind, string $reference, string $said = '', bool $counts = true): array
{
    return ['kind' => $kind, 'reference' => $reference, 'context' => $reference, 'said' => $said, 'counts' => $counts, 'note' => ''];
}

function scheduled(Unit $item, string $dueOn, int $interval = 1): void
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
        ->and($props['recitations'])->toBe(0)
        ->and($props['week'])->toHaveCount(7)
        ->and($props['words'])->toBe(0)
        ->and($props['longest_streak'])->toBe(0)
        ->and($props['new'])->toBe(1)
        ->and($props['box'])->toHaveCount(1)
        ->and($props['improved'])->toBe([])
        ->and($props['trouble'])->toBe([])
        ->and(collect($props['milestones'])->every(fn (array $milestone) => $milestone['current'] < $milestone['target']))->toBeTrue();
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

    $today = Unit::factory()->scripture(Book::John, 3, 20, $this->kjv)->for($this->user)->create();
    scheduled($today, '2026-11-11');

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

test('the calendar covers the last twelve whole weeks, counting each verse or card recited', function () {
    $next = Unit::factory()->scripture(Book::John, 3, 17, $this->kjv)->for($this->user)->create();
    recordAttempt($this->verse, '2026-11-11');
    recordAttempt($next, '2026-11-11');
    recordAttempt($this->verse, '2026-11-10');

    $days = collect(progressProps()['calendar'])->keyBy('date');

    expect($days)->toHaveCount(12 * 7)
        ->and($days->keys()->first())->toBe('2026-08-23')
        ->and($days['2026-11-11']['count'])->toBe(2)
        ->and($days['2026-11-10']['count'])->toBe(1)
        ->and($days['2026-11-09']['count'])->toBe(0)
        ->and($days['2026-11-14']['count'])->toBeNull();
});

test('a card retired by an edit keeps its place in the calendar but not in the totals', function () {
    $document = Document::factory()->for($this->user)->create(['title' => 'Catechism']);
    $card = Unit::factory()->for(Section::factory()->for($document))->for($this->user)->create(['prompt' => 'What is the chief end of man?']);
    recordAttempt($card, '2026-11-11');
    scheduled($card, '2027-01-01', 90);
    $card->forceFill(['archived_at' => now()])->save();

    $props = progressProps();

    expect($props['total_units'])->toBe(1)
        ->and($props['memorized'])->toBe(0)
        ->and($props['recitations'])->toBe(0)
        ->and(collect($props['calendar'])->firstWhere('date', '2026-11-11')['count'])->toBe(1);
});

test('another user\'s progress is not counted', function () {
    $other = User::factory()->create();
    $unit = Unit::factory()->scripture(Book::John, 3, 16, $this->kjv)->for($other)->create();
    recordAttempt($unit, '2026-11-11');
    scheduled($unit, '2026-11-11', 90);

    $props = progressProps();

    expect($props['streak'])->toBe(0)
        ->and($props['memorized'])->toBe(0)
        ->and($props['recitations'])->toBe(0)
        ->and($props['week'][0]['count'])->toBe(0);
});

test('words memorized come from the latest recitation of each memorized verse', function () {
    recordAttempt($this->verse, '2026-11-01', ['target_text' => 'For God']);
    recordAttempt($this->verse, '2026-11-10');
    scheduled($this->verse, '2027-01-01', 30);

    // ESV attempts keep no text, so what was said stands in.
    $esv = Unit::factory()->scripture(Book::John, 3, 17, $this->kjv)->for($this->user)->create();
    recordAttempt($esv, '2026-11-10', ['target_text' => null, 'transcript' => 'for God sent not his Son']);
    scheduled($esv, '2027-01-01', 30);

    $learning = Unit::factory()->scripture(Book::John, 3, 18, $this->kjv)->for($this->user)->create();
    recordAttempt($learning, '2026-11-10');
    scheduled($learning, '2026-11-12', 2);

    $props = progressProps();

    expect($props['words'])->toBe(6 + 6)
        ->and($props['memorized'])->toBe(2)
        ->and($props['learning'])->toBe(1)
        ->and($props['new'])->toBe(0);
});

test('the longest streak is kept after a streak breaks', function () {
    foreach (['2026-11-01', '2026-11-02', '2026-11-03', '2026-11-04', '2026-11-11'] as $day) {
        recordAttempt($this->verse, $day);
    }

    $props = progressProps();

    expect($props['streak'])->toBe(1)
        ->and($props['longest_streak'])->toBe(4)
        ->and(collect($props['milestones'])->firstWhere('key', 'week-streak'))->toMatchArray(['current' => 4, 'target' => 7]);
});

test('milestones are earned as their targets are reached', function () {
    recordAttempt($this->verse, '2026-11-11', ['accuracy' => 100.0]);
    recordAttempt($this->verse, '2026-11-10', ['accuracy' => 90.0]);
    scheduled($this->verse, '2027-01-01', 30);

    $milestones = collect(progressProps()['milestones'])->keyBy('key');
    $earned = $milestones->filter(fn (array $milestone) => $milestone['current'] >= $milestone['target'])->keys()->all();

    // John 3:16 is the whole of what's in the library of John 3.
    expect($earned)->toBe(['first-recitation', 'perfect', 'first-memorized', 'whole'])
        ->and($milestones['first-recitation']['current'])->toBe(2)
        ->and($milestones['ten-memorized'])->toMatchArray(['current' => 1, 'target' => 10]);
});

test('the memory box shows each chapter and text, one cell per verse or card in order', function () {
    scheduled($this->verse, '2027-01-01', 30);
    Unit::factory()->scripture(Book::John, 3, 17, $this->kjv)->for($this->user)->create();
    $psalm = Unit::factory()->scripture(Book::Psalms, 23, 1, $this->kjv)->for($this->user)->create();
    scheduled($psalm, '2026-11-12', 2);

    $document = Document::factory()->for($this->user)->create(['title' => 'Catechism']);
    $section = Section::factory()->for($document)->create();
    $first = Unit::factory()->for($section)->for($this->user)->create(['position' => 1]);
    Unit::factory()->for($section)->for($this->user)->create(['position' => 2]);
    scheduled($first, '2026-11-12', 2);

    expect(progressProps()['box'])->toBe([
        ['label' => 'Psalm 23:1', 'detail' => 'KJV', 'url' => route('library.chapter', ['KJV', Book::Psalms->value, 23]), 'cells' => ['learning']],
        ['label' => 'John 3:16–17', 'detail' => 'KJV', 'url' => route('library.chapter', ['KJV', Book::John->value, 3]), 'cells' => ['memorized', 'new']],
        ['label' => 'Catechism', 'detail' => '2 cards', 'url' => route('documents.show', $document), 'cells' => ['learning', 'new']],
    ]);
});

test('weekly scores average each week, oldest first, and leave quiet weeks empty', function () {
    recordAttempt($this->verse, '2026-11-11', ['accuracy' => 90.0]);
    recordAttempt($this->verse, '2026-11-08', ['accuracy' => 100.0]);
    recordAttempt($this->verse, '2026-10-30', ['accuracy' => 70.0]);

    $weeks = progressProps()['weekly_scores'];

    expect($weeks)->toHaveCount(12)
        ->and($weeks[11])->toBe(['week' => '2026-11-08', 'average' => 95.0, 'count' => 2])
        ->and($weeks[10])->toBe(['week' => '2026-11-01', 'average' => null, 'count' => 0])
        ->and($weeks[9])->toBe(['week' => '2026-10-25', 'average' => 70.0, 'count' => 1])
        ->and($weeks[0]['week'])->toBe('2026-08-23');
});

test('most improved compares the first recitation with the latest, and ignores small gains', function () {
    recordAttempt($this->verse, '2026-11-01', ['accuracy' => 60.0]);
    recordAttempt($this->verse, '2026-11-11', ['accuracy' => 95.0]);

    $steady = Unit::factory()->scripture(Book::John, 3, 17, $this->kjv)->for($this->user)->create();
    recordAttempt($steady, '2026-11-01', ['accuracy' => 90.0]);
    recordAttempt($steady, '2026-11-11', ['accuracy' => 93.0]);

    expect(progressProps()['improved'])->toBe([
        ['item_id' => $this->verse->id, 'label' => 'John 3:16', 'first' => 60, 'latest' => 95],
    ]);
});

test('words to watch come from recent recitations of every verse, each word once', function () {
    $next = Unit::factory()->scripture(Book::John, 3, 17, $this->kjv)->for($this->user)->create();

    foreach (['2026-11-09', '2026-11-10', '2026-11-11'] as $day) {
        recordAttempt($this->verse, $day, notes: [note('changed', 'everlasting', 'eternal')]);
    }

    foreach (['2026-11-10', '2026-11-11'] as $day) {
        recordAttempt($next, $day, notes: [note('changed', 'Everlasting', 'eternal'), note('missed', 'condemn')]);
    }

    // Too long ago to count.
    recordAttempt($next, '2026-07-01', notes: [note('changed', 'world', 'earth')]);
    recordAttempt($next, '2026-07-02', notes: [note('changed', 'world', 'earth')]);

    expect(progressProps()['trouble'])->toBe([
        ['item_id' => $this->verse->id, 'label' => 'John 3:16', 'translation' => 'KJV', 'word' => 'everlasting', 'attempts' => 3, 'said' => 'eternal'],
        ['item_id' => $next->id, 'label' => 'John 3:17', 'translation' => 'KJV', 'word' => 'condemn', 'attempts' => 2, 'said' => null],
    ]);
});

test('a verse history shows attempts, newest first, with what was said and the notes', function () {
    recordAttempt($this->verse, '2026-11-10', [
        'accuracy' => 80.0,
        'grade' => Grade::Again,
        'transcript' => 'For God so loved the earth',
        'summary' => 'One word changed.',
    ], [note('changed', 'world', 'earth')]);
    recordAttempt($this->verse, '2026-11-11');
    scheduled($this->verse, '2026-11-20');

    $this->get(route('history.unit', $this->verse))->assertInertia(fn (Assert $page) => $page
        ->component('progress/history')
        ->where('unit_id', $this->verse->id)
        ->where('label', 'John 3:16')
        ->where('prompt', null)
        ->where('translation', 'KJV')
        ->where('is_esv', false)
        ->where('next_due_on', '2026-11-20')
        ->has('attempts', 2)
        ->where('attempts.0.practiced_on', '2026-11-11')
        ->where('attempts.0.grade', 'easy')
        ->where('attempts.1.grade', 'again')
        ->where('attempts.1.score', 80)
        ->where('attempts.1.threshold', 85)
        ->where('attempts.1.text', 'For God so loved the world')
        ->where('attempts.1.said', 'For God so loved the earth')
        ->where('attempts.1.summary', 'One word changed.')
        ->where('attempts.1.notes', [note('changed', 'world', 'earth')])
        ->where('attempts.1.next_due_on', '2026-11-20')
        ->where('attempts.0.counted', true)
        ->where('trouble_words', [])
        ->where('gaps', [['days' => 1, 'grade' => 'easy', 'practiced_on' => '2026-11-11']])
        ->where('next_due_in', 9));
});

test('a card history shows its question', function () {
    $document = Document::factory()->for($this->user)->create(['title' => 'Catechism']);
    $card = Unit::factory()->for(Section::factory()->for($document))->for($this->user)->create(['prompt' => 'What is the chief end of man?']);

    $this->get(route('history.unit', $card))->assertInertia(fn (Assert $page) => $page
        ->where('label', 'What is the chief end of man?')
        ->where('prompt', 'What is the chief end of man?')
        ->where('translation', null));
});

test('a verse with no attempts still opens', function () {
    $this->get(route('history.unit', $this->verse))->assertInertia(fn (Assert $page) => $page
        ->where('attempts', [])
        ->where('next_due_on', null)
        ->where('gaps', [])
        ->where('next_due_in', null));
});

test('gaps between reviews are the days between counted recitations, in date order', function () {
    recordAttempt($this->verse, '2026-10-01', ['grade' => Grade::Good]);
    recordAttempt($this->verse, '2026-10-01', ['grade' => Grade::Again, 'counted' => false]);
    recordAttempt($this->verse, '2026-10-20', ['grade' => Grade::Hard]);
    recordAttempt($this->verse, '2026-10-02', ['grade' => Grade::Good]);
    recordAttempt($this->verse, '2026-10-05', ['grade' => Grade::Good]);
    recordAttempt($this->verse, '2026-10-21', ['grade' => Grade::Again]);
    scheduled($this->verse, '2026-11-14');

    $this->get(route('history.unit', $this->verse))->assertInertia(fn (Assert $page) => $page
        ->where('gaps', [
            ['days' => 1, 'grade' => 'good', 'practiced_on' => '2026-10-02'],
            ['days' => 3, 'grade' => 'good', 'practiced_on' => '2026-10-05'],
            ['days' => 15, 'grade' => 'hard', 'practiced_on' => '2026-10-20'],
            ['days' => 1, 'grade' => 'again', 'practiced_on' => '2026-10-21'],
        ])
        ->where('next_due_in', 3));
});

test('a verse recited once has no gaps yet, and one overdue is due today', function () {
    recordAttempt($this->verse, '2026-11-01');
    recordAttempt($this->verse, '2026-11-01', ['counted' => false]);
    scheduled($this->verse, '2026-11-05');

    $this->get(route('history.unit', $this->verse))->assertInertia(fn (Assert $page) => $page
        ->has('attempts', 2)
        ->where('attempts.0.counted', false)
        ->where('gaps', [])
        ->where('next_due_in', 0));
});

test('the next review counts days from the practice day, which rolls over at 4 AM', function () {
    scheduled($this->verse, '2026-11-12');
    $this->travelTo('2026-11-12 08:30:00'); // 2:30 AM in Chicago, still November 11.

    $this->get(route('history.unit', $this->verse))->assertInertia(fn (Assert $page) => $page
        ->where('next_due_in', 1));
});

test('history belongs to its owner', function () {
    $other = User::factory()->create();
    $unit = Unit::factory()->scripture(Book::John, 3, 16, $this->kjv)->for($other)->create();

    $this->get(route('history.unit', $unit))->assertNotFound();
});

test('the history page lists the verse\'s trouble words', function () {
    foreach (['2026-11-09', '2026-11-10', '2026-11-11'] as $day) {
        recordAttempt($this->verse, $day, [], [note('changed', 'begotten', 'only'), note('changed', 'thee', 'you', counts: false)]);
    }

    $this->get(route('history.unit', $this->verse))->assertInertia(fn (Assert $page) => $page
        ->where('trouble_words', [['word' => 'begotten', 'attempts' => 3, 'said' => 'only']]));
});

test('trouble words are missed or changed in at least two recitations', function () {
    $attempts = collect([
        (new Attempt)->forceFill(['id' => 1, 'notes' => [note('changed', 'everlasting', 'eternal'), note('missed', 'life.')]]),
        (new Attempt)->forceFill(['id' => 2, 'notes' => [note('changed', 'Everlasting,', 'eternal'), note('missed', 'world')]]),
        (new Attempt)->forceFill(['id' => 3, 'notes' => [note('changed', 'everlasting', 'endless'), note('missed', '“world”')]]),
    ]);

    expect((new TroubleWords)->from($attempts))->toBe([
        ['word' => 'everlasting', 'attempts' => 3, 'said' => 'eternal'],
        ['word' => 'world', 'attempts' => 2, 'said' => null],
    ]);
});

test('forgiven differences, additions, moves and repeats within one recitation are not trouble', function () {
    $attempts = collect([
        (new Attempt)->forceFill(['id' => 4, 'notes' => [
            note('changed', 'thee', 'you', counts: false),
            note('added', 'world', 'whole'),
            note('moved', 'so loved', 'loved so'),
            note('missed', 'only'),
            note('missed', 'only'),
        ]]),
        (new Attempt)->forceFill(['id' => 5, 'notes' => [
            note('changed', 'thee', 'you', counts: false),
            note('added', 'world', 'whole'),
            note('moved', 'so loved', 'loved so'),
        ]]),
    ]);

    expect((new TroubleWords)->from($attempts))->toBe([]);
});

test('a skipped verse or a whole missed clause says nothing about any one word', function () {
    $attempts = collect([
        (new Attempt)->forceFill(['id' => 6, 'notes' => [note('missed', 'For God so loved the world')]]),
        (new Attempt)->forceFill(['id' => 7, 'notes' => [note('missed', 'For God so loved the world')]]),
        (new Attempt)->forceFill(['id' => 8, 'notes' => null]),
    ]);

    expect((new TroubleWords)->from($attempts))->toBe([]);
});
