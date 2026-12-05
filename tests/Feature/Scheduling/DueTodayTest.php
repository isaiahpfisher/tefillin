<?php

use App\Bible\Book;
use App\Grading\Judge\Verdict;
use App\Models\Document;
use App\Models\ReviewState;
use App\Models\Section;
use App\Models\TranscriptionUsage;
use App\Models\Translation;
use App\Models\Unit;
use App\Models\User;
use App\Scheduling\DueToday;
use App\Scheduling\RecordAttempt;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create(['timezone' => 'America/Chicago']);
    $this->kjv = Translation::factory()->create(['code' => 'KJV']);
    $this->today = $this->user->today()->date;
    $this->actingAs($this->user);
});

function scheduleDue(Unit $item, User $user, string $dueOn): void
{
    $item->reviewState()->save(new ReviewState([
        'user_id' => $user->id,
        'stability' => 1.0,
        'difficulty' => 5.0,
        'interval_days' => 1,
        'last_reviewed_on' => '2026-01-01',
        'due_on' => $dueOn,
        'reviews' => 1,
    ]));
}

function dueVerse(Book $book, int $chapter, int $verse, ?Translation $translation = null, ?string $dueOn = null): Unit
{
    $unit = Unit::factory()->scripture($book, $chapter, $verse, $translation ?? test()->kjv)->for(test()->user)->create();
    scheduleDue($unit, test()->user, $dueOn ?? test()->today);

    return $unit;
}

/**
 * @return array<int, mixed>
 */
function dueItems(): array
{
    return test()->get(route('dashboard'))->assertOk()->viewData('page')['props']['items'];
}

test('adjacent due verses become one run, as in the spec', function () {
    $units = collect([1, 2, 3, 4, 12])->map(fn (int $verse) => dueVerse(Book::Romans, 8, $verse));

    $items = dueItems();

    expect(array_column($items, 'title'))->toBe(['Romans 8:1–4', 'Romans 8:12'])
        ->and(array_column($items, 'detail'))->toBe(['4 verses · KJV', '1 verse · KJV'])
        ->and(array_column($items, 'kind'))->toBe(['verse', 'verse'])
        ->and(array_column($items, 'source'))->toBe(['Romans 8 · KJV', 'Romans 8 · KJV'])
        ->and(array_column($items, 'label'))->toBe(['Romans 8:1–4', 'Romans 8:12'])
        ->and(array_column($items, 'count'))->toBe([4, 1])
        ->and(array_column($items, 'key'))->toBe(['units-'.$units->take(4)->pluck('id')->implode('-'), 'units-'.$units[4]->id])
        ->and($items[0]['query'])->toBe(['units' => $units->take(4)->pluck('id')->all()])
        ->and($items[1]['query'])->toBe(['units' => [$units[4]->id]]);
});

test('runs stop at chapters, books, and translations', function () {
    $other = Translation::factory()->create(['code' => 'WEB']);

    dueVerse(Book::Romans, 7, 25);
    dueVerse(Book::Romans, 8, 1);
    dueVerse(Book::John, 3, 16);
    dueVerse(Book::John, 3, 17, $other);

    expect(array_column(dueItems(), 'title'))->toHaveCount(4);
});

test('verses are listed in Bible order, whatever order they were added', function () {
    dueVerse(Book::Romans, 8, 1);
    dueVerse(Book::Genesis, 1, 1);
    dueVerse(Book::John, 3, 16);

    expect(array_column(dueItems(), 'title'))->toBe(['Genesis 1:1', 'John 3:16', 'Romans 8:1']);
});

test('only verses that are due count: overdue yes, future and unpracticed no', function () {
    dueVerse(Book::John, 3, 16, dueOn: '2020-01-01');
    dueVerse(Book::John, 3, 18, dueOn: '2999-01-01');
    Unit::factory()->scripture(Book::John, 3, 20, $this->kjv)->for($this->user)->create();

    expect(array_column(dueItems(), 'title'))->toBe(['John 3:16']);
});

test('no lead-in verses are added to a run', function () {
    Unit::factory()->scripture(Book::John, 3, 15, $this->kjv)->for($this->user)->create();
    $due = dueVerse(Book::John, 3, 16);

    expect(dueItems()[0]['query'])->toBe(['units' => [$due->id]]);
});

test('custom units run by position within a section', function () {
    $document = Document::factory()->for($this->user)->create(['title' => 'Catechism']);
    $section = Section::factory()->for($document)->create(['title' => 'Part one', 'position' => 1]);
    $make = function (int $position) use ($section) {
        $unit = Unit::factory()->for($section)->for($this->user)->create(['position' => $position, 'prompt' => "Q{$position}?"]);
        scheduleDue($unit, $this->user, $this->today);
    };

    $make(1);
    $make(2);
    $make(5);

    $items = dueItems();

    // Several cards go by the text's name, and one by its question.
    expect(array_column($items, 'title'))->toBe(['Catechism', 'Q5?'])
        ->and(array_column($items, 'detail'))->toBe(['Part one · 2 cards', 'Catechism · Part one'])
        ->and(array_column($items, 'kind'))->toBe(['card', 'card'])
        // Today shows where each is from once, and exactly which cards.
        ->and(array_column($items, 'source'))->toBe(['Catechism · Part one', 'Catechism · Part one'])
        ->and(array_column($items, 'label'))->toBe(['Cards 1–2', 'Q5?']);
});

test('a whole section due at once names its text and section', function () {
    $document = Document::factory()->for($this->user)->create(['title' => 'Catechism']);
    $section = Section::factory()->for($document)->create(['title' => 'Part one', 'position' => 1]);

    foreach ([1, 2] as $position) {
        $unit = Unit::factory()->for($section)->for($this->user)->create(['position' => $position, 'prompt' => "Q{$position}?"]);
        scheduleDue($unit, $this->user, $this->today);
    }

    expect(array_column(dueItems(), 'title'))->toBe(['Catechism'])
        ->and(array_column(dueItems(), 'detail'))->toBe(['Part one · 2 cards']);
});

test('runs stop at sections, and texts come after the Bible in document order', function () {
    $document = Document::factory()->for($this->user)->create(['title' => 'Catechism']);
    $second = Section::factory()->for($document)->create(['title' => 'Part two', 'position' => 2]);
    $first = Section::factory()->for($document)->create(['title' => 'Part one', 'position' => 1]);

    // The last card of one section and the first of the next are still separate recitations (§6.1).
    foreach ([[$second, 1], [$first, 1]] as [$section, $position]) {
        $unit = Unit::factory()->for($section)->for($this->user)->create(['position' => $position, 'prompt' => "{$section->title}?"]);
        scheduleDue($unit, $this->user, $this->today);
    }

    dueVerse(Book::John, 3, 16);

    expect(array_column(dueItems(), 'title'))->toBe(['John 3:16', 'Part one?', 'Part two?']);
});

test('cards retired by an edit and other users are left out', function () {
    dueVerse(Book::John, 3, 16);
    Unit::query()->update(['archived_at' => now()]);

    $other = User::factory()->create();
    $unit = Unit::factory()->scripture(Book::John, 3, 17, $this->kjv)->for($other)->create();
    scheduleDue($unit, $other, '2020-01-01');

    expect(dueItems())->toBe([]);
});

test('the page says the practice day, which rolls over at 4 AM local time', function () {
    $this->travelTo('2026-11-03 08:30:00'); // 2:30 AM in Chicago, still November 2.

    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->component('dashboard')
        ->where('date', 'Monday, November 2')
        ->where('has_library', false));
});

test('the page knows when the library has items and the allowance is used up', function () {
    Unit::factory()->scripture(Book::John, 3, 16, $this->kjv)->for($this->user)->create();
    TranscriptionUsage::create(['user_id' => $this->user->id, 'practiced_on' => $this->today, 'seconds' => 999999]);

    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('has_library', true)
        ->where('exhausted', true));
});

test('one click from Today asks the recitation page to start', function () {
    $due = dueVerse(Book::John, 3, 16);

    $this->get(route('recitations.create', ['units' => [$due->id], 'start' => 1]))
        ->assertInertia(fn (Assert $page) => $page->where('autostart', true));

    $this->get(route('recitations.create', ['units' => [$due->id]]))
        ->assertInertia(fn (Assert $page) => $page->where('autostart', false));
});

test('it does not start on its own when the allowance is used up', function () {
    $due = dueVerse(Book::John, 3, 16);
    TranscriptionUsage::create(['user_id' => $this->user->id, 'practiced_on' => $this->today, 'seconds' => 999999]);

    $this->get(route('recitations.create', ['units' => [$due->id], 'start' => 1]))
        ->assertInertia(fn (Assert $page) => $page->where('autostart', false));
});

/**
 * @return array<string, mixed>
 */
function todayPlan(): array
{
    return test()->get(route('dashboard'))->assertOk()->viewData('page')['props'];
}

test('new verses are offered to learn, up to the number a day', function () {
    $this->user->update(['new_per_day' => 2]);
    $units = collect([1, 2, 3, 5])->map(fn (int $verse) => Unit::factory()->scripture(Book::Psalms, 23, $verse, $this->kjv)->for($this->user)->create());

    $plan = todayPlan();

    expect(array_column($plan['learn'], 'title'))->toBe(['Psalm 23:1–2'])
        ->and($plan['learn'][0]['query'])->toBe(['units' => $units->take(2)->pluck('id')->all()])
        ->and($plan['more_new'])->toBe(2)
        ->and($plan['new_per_day'])->toBe(2)
        ->and($plan['next_new'])->toBeNull();
});

test('a new verse recited for the first time today uses up one of the day\'s', function () {
    $first = Unit::factory()->scripture(Book::Psalms, 23, 1, $this->kjv)->for($this->user)->create();
    Unit::factory()->scripture(Book::Psalms, 23, 2, $this->kjv)->for($this->user)->create();

    expect(array_column(todayPlan()['learn'], 'title'))->toBe(['Psalm 23:1']);

    app(RecordAttempt::class)->forUnit($first, new Verdict(100, 'said', 'Word for word.'), 100, 85, 'The LORD is my shepherd.');

    $plan = todayPlan();

    expect($plan['learn'])->toBe([])
        ->and($plan['more_new'])->toBe(1)
        ->and($plan['next_new']['title'])->toBe('Psalm 23:2');
});

test('no new verses are suggested when the number a day is zero', function () {
    $this->user->update(['new_per_day' => 0]);
    Unit::factory()->scripture(Book::Psalms, 23, 1, $this->kjv)->for($this->user)->create();

    expect(todayPlan()['learn'])->toBe([]);
});

test('after time away, the most forgotten come due first and the rest wait', function () {
    $units = collect(range(1, DueToday::DAILY_REVIEWS + 2))->map(fn (int $verse) => dueVerse(Book::Psalms, 119, $verse));
    // Two verses with strong memories are the safest to leave for tomorrow.
    foreach ([$units[0], $units[5]] as $strong) {
        $strong->reviewState->update(['stability' => 500.0]);
    }

    $plan = todayPlan();
    $ids = collect($plan['items'])->flatMap(fn (array $run) => $run['query']['units']);

    expect($ids)->toHaveCount(DueToday::DAILY_REVIEWS)
        ->and($ids)->not->toContain($units[0]->id)
        ->and($ids)->not->toContain($units[5]->id)
        ->and($plan['more_reviews'])->toBe(2);
});
