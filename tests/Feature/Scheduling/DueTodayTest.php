<?php

use App\Bible\Book;
use App\Models\Document;
use App\Models\Passage;
use App\Models\ReviewState;
use App\Models\Section;
use App\Models\TranscriptionUsage;
use App\Models\Translation;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create(['timezone' => 'America/Chicago']);
    $this->kjv = Translation::factory()->create(['code' => 'KJV']);
    $this->today = $this->user->today()->date;
    $this->actingAs($this->user);
});

function scheduleDue(Model $item, User $user, string $dueOn): void
{
    /** @var Unit|Passage $item */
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

test('due passages are separate items before the runs, and say which due verses they review', function () {
    dueVerse(Book::Psalms, 23, 1);

    $passage = Passage::factory()->for($this->user)->create(['translation_id' => $this->kjv->id, 'book' => Book::Psalms, 'chapter' => 23, 'start_verse' => 1, 'end_verse' => 6]);
    $passage->units()->sync(Unit::where('verse', 1)->pluck('id')->mapWithKeys(fn (int $id, int $i) => [$id => ['position' => $i + 1]])->all());
    scheduleDue($passage, $this->user, $this->today);

    $items = dueItems();

    expect(array_column($items, 'title'))->toBe(['Recite all of Psalm 23', 'Psalm 23:1'])
        ->and($items[0]['detail'])->toBe('1 verse · KJV · also reviews 1 due verse')
        ->and($items[0]['query'])->toBe(['passage' => $passage->id]);
});

test('due passages are listed in Bible order, whatever order they were added', function () {
    foreach ([[Book::Revelation, 22], [Book::Genesis, 1], [Book::Psalms, 23], [Book::Psalms, 8]] as [$book, $chapter]) {
        $passage = Passage::factory()->for($this->user)->create(['translation_id' => $this->kjv->id, 'book' => $book, 'chapter' => $chapter, 'start_verse' => 1, 'end_verse' => 2]);
        scheduleDue($passage, $this->user, $this->today);
    }

    expect(array_column(dueItems(), 'title'))->toBe([
        'Recite all of Genesis 1:1–2', 'Recite all of Psalm 8:1–2', 'Recite all of Psalm 23:1–2', 'Recite all of Revelation 22:1–2',
    ]);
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

    expect(array_column($items, 'title'))->toBe(['Q1? + 1 more', 'Q5?'])
        ->and(array_column($items, 'detail'))->toBe(['2 items · Catechism', '1 item · Catechism']);
});

test('archived items and other users are left out', function () {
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
