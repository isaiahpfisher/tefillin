<?php

use App\Bible\Book;
use App\Enums\Grade;
use App\Enums\TextSource;
use App\Models\Attempt;
use App\Models\RecitationSession;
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

test('an empty library has no Bible and no texts', function () {
    $this->get(route('library.index'))->assertInertia(fn (Assert $page) => $page
        ->component('library/index')
        ->where('bible', [])
        ->where('texts', []));
});

test('adding references files them by translation, book and chapter', function () {
    addScripture('Rom 8:1-3; John 3:16; Ps 1', $this->kjv)->assertRedirect(route('library.index'))->assertSessionHasNoErrors();

    $this->get(route('library.index'))->assertInertia(fn (Assert $page) => $page
        ->has('bible', 1)
        ->where('bible.0.code', 'KJV')
        ->where('bible.0.name', 'King James Version')
        ->where('bible.0.books.0.label', 'Psalms')
        ->where('bible.0.books.0.chapters.0', [
            'chapter' => 1,
            'label' => 'Psalm 1',
            'total' => 6,
            'items' => 6,
            'new' => 6,
            'learning' => 0,
            'memorized' => 0,
            'due' => 0,
        ])
        ->where('bible.0.books.1.label', 'John')
        ->where('bible.0.books.1.chapters.0.items', 1)
        ->where('bible.0.books.1.chapters.0.total', 36)
        ->where('bible.0.books.2.label', 'Romans')
        ->where('bible.0.books.2.chapters.0.items', 3));
});

test('each chapter says how many verses are learning, memorized and due', function () {
    addScripture('Jude 1-3', $this->kjv);
    $today = $this->user->today()->date;
    [$first, $second] = Unit::orderBy('verse')->get();
    $first->reviewState()->save(reviewState($this->user, $today));
    $second->reviewState()->save(reviewState($this->user, '2999-01-01', interval: 30));

    $this->get(route('library.index'))->assertInertia(fn (Assert $page) => $page
        ->where('bible.0.books.0.chapters.0.items', 3)
        ->where('bible.0.books.0.chapters.0.new', 1)
        ->where('bible.0.books.0.chapters.0.learning', 1)
        ->where('bible.0.books.0.chapters.0.memorized', 1)
        ->where('bible.0.books.0.chapters.0.due', 1));
});

test('adding verses from one chapter opens that chapter', function () {
    addScripture('Rom 8:1-3', $this->kjv)->assertRedirect(route('library.chapter', ['KJV', Book::Romans->value, 8]));
});

test('the toast says what was added, or that nothing was', function () {
    addScripture('Rom 8:1-3', $this->kjv)->assertInertiaFlash('toast.message', 'Added 3 verses.');
    addScripture('Rom 8:1-4', $this->kjv)->assertInertiaFlash('toast.message', 'Added 1 verse.');
    addScripture('Rom 8:1-3', $this->kjv)->assertInertiaFlash('toast.message', 'Those are already in your library.');
});

test('a bad reference comes back as a form error and adds nothing', function (string $references) {
    addScripture($references, $this->kjv)->assertSessionHasErrors('references');

    expect(Unit::count())->toBe(0);
})->with(['', 'Rom 8:40', 'John 3:16; Rom 99:1']);

test('a reference with no book it knows is searched for instead, and adds nothing', function () {
    addScripture('Hezekiah 1:1', $this->kjv)->assertRedirect(route('library.add', ['find' => 'Hezekiah 1:1', 'translation' => $this->kjv->id]));

    expect(Unit::count())->toBe(0);
});

test('a verse the ESV leaves out comes back as a form error', function () {
    addScripture('Matthew 17:21', Translation::factory()->create(['source' => TextSource::Esv]))
        ->assertSessionHasErrors('references');

    expect(Unit::count())->toBe(0);
});

test('other users never appear in the library, and their chapters are not found', function () {
    $other = User::factory()->create();
    Unit::factory()->scripture(Book::John, 3, 16, $this->kjv)->for($other)->create();

    $this->get(route('library.index'))->assertInertia(fn (Assert $page) => $page->where('bible', [])->where('texts', []));
    $this->get(route('library.chapter', ['KJV', Book::John->value, 3]))->assertNotFound();
});

test('a chapter shows its text, schedule and last scores', function () {
    foreach ([1 => 'first', 2 => 'second'] as $verse => $text) {
        Verse::forceCreate(['translation_id' => $this->kjv->id, 'book' => Book::Jude, 'chapter' => 1, 'verse' => $verse, 'text' => $text]);
    }

    addScripture('Jude 1-2', $this->kjv);

    $today = $this->user->today()->date;
    $unit = Unit::where('verse', 1)->firstOrFail();
    $unit->reviewState()->save(reviewState($this->user, $today));
    libraryAttempt($unit, 72.4);
    libraryAttempt($unit, 96.6);

    $this->get(route('library.chapter', ['KJV', Book::Jude->value, 1]))->assertInertia(fn (Assert $page) => $page
        ->component('library/chapter')
        ->where('label', 'Jude 1–2')
        ->where('chapter_label', 'Jude')
        ->where('threshold', $this->user->threshold)
        ->where('total', 25)
        ->where('text_available', true)
        ->where('translation.is_esv', false)
        ->where('progress.items', 2)
        ->where('progress.due', 1)
        ->where('verses.0.id', $unit->id)
        ->where('verses.0.verse', 1)
        ->where('verses.0.text', 'first')
        ->where('verses.0.status', 'learning')
        ->where('verses.0.due_on', $today)
        ->where('verses.0.is_due', true)
        ->where('verses.0.last_score', 97)
        ->where('verses.1.text', 'second')
        ->where('verses.1.status', 'new')
        ->where('verses.1.due_on', null)
        ->where('verses.1.is_due', false)
        ->where('verses.1.last_score', null));
});

test('a verse can be taken out of the library, with its history and open recitations', function () {
    addScripture('Jude 1-2', $this->kjv);
    [$first, $second] = Unit::orderBy('verse')->get();
    $first->reviewState()->save(reviewState($this->user, '2999-01-01'));
    libraryAttempt($first, 90);
    $session = RecitationSession::create(['user_id' => $this->user->id, 'unit_ids' => [$first->id, $second->id], 'threshold' => 85, 'hinted' => []]);

    $this->from(route('library.chapter', ['KJV', Book::Jude->value, 1]))
        ->delete(route('library.destroy-verse', $first))
        ->assertRedirect(route('library.chapter', ['KJV', Book::Jude->value, 1]))
        ->assertInertiaFlash('toast.message', 'Jude 1 is out of your library.');

    expect(Unit::pluck('id')->all())->toBe([$second->id])
        ->and(ReviewState::count())->toBe(0)
        ->and(Attempt::count())->toBe(0)
        ->and(RecitationSession::find($session->id))->toBeNull();

    // The chapter's last verse goes back to the library.
    $this->delete(route('library.destroy-verse', $second))->assertRedirect(route('library.index'));
});

test('a whole chapter can be taken out of the library', function () {
    addScripture('Ps 23; John 3:16', $this->kjv);

    $this->delete(route('library.destroy-chapter', ['KJV', Book::Psalms->value, 23]))
        ->assertRedirect(route('library.index'))
        ->assertInertiaFlash('toast.message', 'Psalm 23 is out of your library.');

    expect(Unit::sole()->promptText())->toBe('John 3:16');
});

test('other users’ verses and texts can not be deleted', function () {
    $other = User::factory()->create();
    $verse = Unit::factory()->scripture(Book::John, 3, 16, $this->kjv)->for($other)->create();
    $card = Unit::factory()->create();

    $this->delete(route('library.destroy-verse', $verse))->assertNotFound();
    $this->delete(route('library.destroy-verse', $card))->assertNotFound();
    $this->delete(route('library.destroy-chapter', ['KJV', Book::John->value, 3]))->assertNotFound();

    expect(Unit::count())->toBe(2);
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

function reviewState(User $user, string $dueOn, int $interval = 1): ReviewState
{
    return new ReviewState([
        'user_id' => $user->id,
        'stability' => 1.0,
        'difficulty' => 5.0,
        'interval_days' => $interval,
        'last_reviewed_on' => '2026-01-01',
        'due_on' => $dueOn,
        'reviews' => 1,
    ]);
}

function libraryAttempt(Unit $unit, float $accuracy): Attempt
{
    return $unit->attempts()->create([
        'user_id' => $unit->user_id,
        'translation_id' => $unit->translation_id,
        'threshold' => 85,
        'accuracy' => $accuracy,
        'grade' => Grade::forScore($accuracy, 85),
        'transcript' => 'said',
        'target_text' => 'text',
        'summary' => 'Fine.',
        'notes' => [],
        'hinted' => [],
        'practiced_on' => $unit->user->today()->date,
    ]);
}

test('the add page lists translations, every book with its chapters and verses, and the starter texts', function () {
    $this->user->update(['default_translation_id' => $this->kjv->id]);

    $this->get(route('library.add'))->assertInertia(fn (Assert $page) => $page
        ->component('library/add')
        ->where('tab', 'bible')
        ->where('references', '')
        ->has('translations', 1)
        ->where('translations.0.code', 'KJV')
        ->where('default_translation_id', $this->kjv->id)
        ->where('starters.0', [
            'slug' => 'apostles-creed',
            'title' => 'The Apostles’ Creed',
            'kind' => 'Creed',
            'description' => 'The oldest summary of the faith, in three parts.',
            'cards' => 3,
        ])
        ->where('starters.4.slug', 'westminster-shorter-catechism')
        ->where('starters.4.cards', 107)
        ->has('books', 66)
        ->where('books.18.label', 'Psalms')
        ->where('books.18.chapter_label', 'Psalm')
        ->where('books.18.verses.22', 6)
        ->has('books.18.verses', 150)
        ->where('books.64.verses', [25]));

});

test('the add page opens on the tab asked for, and on the Bible otherwise', function (?string $asked, string $tab) {
    $this->get(route('library.add', ['tab' => $asked]))->assertInertia(fn (Assert $page) => $page->where('tab', $tab));
})->with([
    'creeds' => ['creeds', 'creeds'],
    'your own' => ['own', 'own'],
    'the old text tab' => ['text', 'bible'],
    'unknown' => ['other', 'bible'],
    'none' => [null, 'bible'],
]);

test('the add page can be opened with references to add', function () {
    $this->get(route('library.add', ['references' => 'John 3:16-18']))
        ->assertInertia(fn (Assert $page) => $page->where('references', 'John 3:16-18'));

    $this->get(route('library.add', ['references' => str_repeat('a', 300)]))
        ->assertInertia(fn (Assert $page) => $page->where('references', str_repeat('a', 200)));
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
        ->and(Unit::where('book', Book::Romans)->orderBy('verse')->pluck('verse')->all())->toBe([28, 29, 30]);
});

test('adding the same selection twice changes nothing', function () {
    $range = [['book' => Book::Psalms->value, 'chapter' => 23, 'from' => 1, 'to' => 6]];

    addRanges($range, $this->kjv);
    addRanges($range, $this->kjv)
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('library.chapter', ['KJV', Book::Psalms->value, 23]))
        ->assertInertiaFlash('toast.message', 'Those are already in your library.');

    expect(Unit::count())->toBe(6);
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

test('browsing refuses a verse the ESV leaves out', function () {
    $esv = Translation::factory()->create(['code' => 'ESV', 'source' => TextSource::Esv]);

    addRanges([['book' => Book::Matthew->value, 'chapter' => 17, 'from' => 21, 'to' => 21]], $esv)->assertSessionHasErrors('ranges');

    expect(Unit::count())->toBe(0);
});

test('guests can not browse or add', function () {
    auth()->logout();

    $this->get(route('library.add'))->assertRedirect(route('login'));
    addRanges([], $this->kjv)->assertRedirect(route('login'));
});
