<?php

use App\Bible\Book;
use App\Enums\TextSource;
use App\Models\Passage;
use App\Models\ReviewState;
use App\Models\Translation;
use App\Models\Unit;
use App\Models\User;
use App\Models\Verse;
use App\Services\Esv\EsvClient;
use App\Services\Esv\EsvRequestFailed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->kjv = Translation::factory()->create(['code' => 'KJV', 'name' => 'King James Version']);
    $this->actingAs($this->user);
});

function addScripture(string $references, Translation $translation)
{
    return test()->post(route('library.store'), ['references' => $references, 'translation_id' => $translation->id]);
}

test('guests are redirected to log in', function () {
    auth()->logout();

    $this->get(route('library.index'))->assertRedirect(route('login'));
    $this->post(route('library.store'))->assertRedirect(route('login'));
});

test('an empty library has no tree but still offers translations', function () {
    $this->get(route('library.index'))->assertInertia(fn (Assert $page) => $page
        ->component('library/index')
        ->where('tree', [])
        ->has('translations', 1));
});

test('adding references builds the tree', function () {
    addScripture('Rom 8:1-3; John 3:16; Ps 1', $this->kjv)->assertRedirect()->assertSessionHasNoErrors();

    $this->get(route('library.index'))->assertInertia(fn (Assert $page) => $page
        ->has('tree', 1)
        ->where('tree.0.code', 'KJV')
        ->where('tree.0.books.0.label', 'Psalms')
        ->where('tree.0.books.0.chapters.0', [
            'chapter' => 1,
            'book' => Book::Psalms->value,
            'label' => 'Psalm 1',
            'verses' => 6,
            'passages' => 1,
        ])
        ->where('tree.0.books.1.label', 'John')
        ->where('tree.0.books.1.chapters.0.passages', 0)
        ->where('tree.0.books.2.label', 'Romans')
        ->where('tree.0.books.2.chapters.0.verses', 3));
});

test('the toast says what was added, or that nothing was', function () {
    addScripture('Rom 8:1-3', $this->kjv)->assertInertiaFlash('toast.message', 'Added 3 verses and 1 passage.');
    addScripture('Rom 8:1-3', $this->kjv)->assertInertiaFlash('toast.message', 'Those are already in your library.');
    addScripture('John 3:16', $this->kjv)->assertInertiaFlash('toast.message', 'Added 1 verse.');
});

test('a bad reference comes back as a form error and adds nothing', function (string $references) {
    addScripture($references, $this->kjv)->assertSessionHasErrors('references');

    expect(Unit::count())->toBe(0);
})->with(['', 'Hezekiah 1:1', 'John 3:16; Rom 99:1']);

test('the ESV limit comes back as a form error', function () {
    addScripture('Philemon 1-25', Translation::factory()->create(['source' => TextSource::Esv]))
        ->assertSessionHasErrors('references');

    expect(Unit::count())->toBe(0);
});

test('other users never appear in the tree, and their chapters are not found', function () {
    $other = User::factory()->create();
    Unit::factory()->for($other)->create(['translation_id' => $this->kjv->id, 'book' => Book::John, 'chapter' => 3, 'verse' => 16]);

    $this->get(route('library.index'))->assertInertia(fn (Assert $page) => $page->where('tree', []));
    $this->get(route('library.chapter', ['KJV', Book::John->value, 3]))->assertNotFound();
});

test('archived items are left out of the tree', function () {
    addScripture('John 3:16', $this->kjv);
    Unit::query()->update(['archived_at' => now()]);

    $this->get(route('library.index'))->assertInertia(fn (Assert $page) => $page->where('tree', []));
});

test('a chapter shows its text, passages, and schedule', function () {
    foreach ([1 => 'first', 2 => 'second'] as $verse => $text) {
        Verse::forceCreate(['translation_id' => $this->kjv->id, 'book' => Book::Jude, 'chapter' => 1, 'verse' => $verse, 'text' => $text]);
    }

    addScripture('Jude 1-2', $this->kjv);

    $today = $this->user->today()->date;
    $unit = Unit::where('verse', 1)->firstOrFail();
    $unit->reviewState()->save(reviewState($this->user, $today));
    Passage::firstOrFail()->reviewState()->save(reviewState($this->user, '2999-01-01'));

    $this->get(route('library.chapter', ['KJV', Book::Jude->value, 1]))->assertInertia(fn (Assert $page) => $page
        ->component('library/chapter')
        ->where('label', 'Jude')
        ->where('text_available', true)
        ->where('translation.is_esv', false)
        ->where('verses.0.text', 'first')
        ->where('verses.0.due_on', $today)
        ->where('verses.0.is_due', true)
        ->where('verses.1.due_on', null)
        ->where('verses.1.is_due', false)
        ->where('passages.0.label', 'Jude 1–2')
        ->where('passages.0.verses', 2)
        ->where('passages.0.is_due', false));
});

test('a chapter outside the book is not found', function () {
    $this->get(route('library.chapter', ['KJV', Book::Jude->value, 2]))->assertNotFound();
    $this->get(route('library.chapter', ['KJV', 99, 1]))->assertNotFound();
    $this->get(route('library.chapter', ['XXX', Book::Jude->value, 1]))->assertNotFound();
});

test('when the ESV fails the chapter still opens, without text', function () {
    $esv = Translation::factory()->create(['code' => 'ESV', 'source' => TextSource::Esv]);
    addScripture('John 3:16', $esv);

    $this->mock(EsvClient::class)->shouldReceive('verses')->andThrow(new EsvRequestFailed('down'));

    $this->get(route('library.chapter', ['ESV', Book::John->value, 3]))->assertInertia(fn (Assert $page) => $page
        ->where('text_available', false)
        ->where('translation.is_esv', true)
        ->where('verses.0.text', null));
});

function reviewState(User $user, string $dueOn): ReviewState
{
    return new ReviewState([
        'user_id' => $user->id,
        'stability' => 1.0,
        'difficulty' => 5.0,
        'interval_days' => 1,
        'last_reviewed_on' => '2026-01-01',
        'due_on' => $dueOn,
        'reviews' => 1,
    ]);
}

test('the browse page lists every book with its chapters and verses', function () {
    $this->user->update(['default_translation_id' => $this->kjv->id]);

    $this->get(route('library.browse'))->assertInertia(fn (Assert $page) => $page
        ->component('library/browse')
        ->where('default_translation_id', $this->kjv->id)
        ->has('books', 66)
        ->where('books.18.label', 'Psalms')
        ->where('books.18.chapter_label', 'Psalm')
        ->where('books.18.verses.22', 6)
        ->has('books.18.verses', 150)
        ->where('books.64.verses', [25]));
});

function addRanges(array $ranges, Translation $translation)
{
    return test()->post(route('library.add-ranges'), ['translation_id' => $translation->id, 'ranges' => $ranges]);
}

test('browsing follows the same rules as typing references', function () {
    addRanges([
        ['book' => Book::Psalms->value, 'chapter' => 23, 'from' => 1, 'to' => 6],
        ['book' => Book::Romans->value, 'chapter' => 8, 'from' => 28, 'to' => 30],
        ['book' => Book::John->value, 'chapter' => 3, 'from' => 16, 'to' => 16],
    ], $this->kjv)->assertRedirect(route('library.index'))->assertSessionHasNoErrors();

    expect(Unit::count())->toBe(10)
        ->and(Passage::pluck('end_verse')->sort()->values()->all())->toBe([6, 30]);
});

test('adding the same selection twice changes nothing', function () {
    $range = [['book' => Book::Psalms->value, 'chapter' => 23, 'from' => 1, 'to' => 6]];

    addRanges($range, $this->kjv);
    addRanges($range, $this->kjv)->assertSessionHasNoErrors();

    expect(Unit::count())->toBe(6)->and(Passage::count())->toBe(1);
});

test('nothing is added if any selection is invalid', function (array $bad) {
    addRanges([
        ['book' => Book::Psalms->value, 'chapter' => 23, 'from' => 1, 'to' => 6],
        $bad,
    ], $this->kjv)->assertSessionHasErrors('ranges');

    expect(Unit::count())->toBe(0);
})->with([
    'no such book' => [['book' => 67, 'chapter' => 1, 'from' => 1, 'to' => 1]],
    'no such chapter' => [['book' => Book::Jude->value, 'chapter' => 2, 'from' => 1, 'to' => 1]],
    'past the last verse' => [['book' => Book::Jude->value, 'chapter' => 1, 'from' => 1, 'to' => 26]],
    'backwards' => [['book' => Book::Jude->value, 'chapter' => 1, 'from' => 5, 'to' => 2]],
]);

test('a selection must not be empty or malformed', function () {
    addRanges([], $this->kjv)->assertSessionHasErrors('ranges');
    addRanges([['book' => 'x', 'chapter' => 1, 'from' => 1, 'to' => 1]], $this->kjv)->assertSessionHasErrors('ranges.0.book');
});

test('a selection can only be so large', function () {
    addRanges(array_fill(0, 501, ['book' => Book::Jude->value, 'chapter' => 1, 'from' => 1, 'to' => 1]), $this->kjv)->assertSessionHasErrors('ranges');
});

test('browsing respects the ESV limit', function () {
    $esv = Translation::factory()->create(['code' => 'ESV', 'source' => TextSource::Esv]);

    addRanges([['book' => Book::Jude->value, 'chapter' => 1, 'from' => 1, 'to' => 25]], $esv)->assertSessionHasErrors('ranges');

    expect(Unit::count())->toBe(0);
});

test('guests can not browse or add', function () {
    auth()->logout();

    $this->get(route('library.browse'))->assertRedirect(route('login'));
    addRanges([], $this->kjv)->assertRedirect(route('login'));
});
