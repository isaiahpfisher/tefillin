<?php

use App\Bible\Book;
use App\Models\ReviewState;
use App\Models\Translation;
use App\Models\Unit;
use App\Models\User;
use App\Models\Verse;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    $this->kjv = Translation::factory()->create(['code' => 'KJV']);

    foreach (range(1, 6) as $verse) {
        Verse::forceCreate(['translation_id' => $this->kjv->id, 'book' => Book::Psalms, 'chapter' => 23, 'verse' => $verse, 'text' => "Psalm twenty-three {$verse}."]);
    }
});

function preview(string $references): array
{
    return test()->getJson(route('library.preview', ['references' => $references, 'translation_id' => test()->kjv->id]))
        ->assertOk()
        ->json();
}

test('a reference previews its label, count, and text before it is added', function () {
    expect(preview('ps 23:1-2'))->toBe([
        'status' => 'passage',
        'label' => 'Psalm 23:1–2',
        'verse_count' => 2,
        'verses' => [
            ['chapter' => 23, 'number' => 1, 'text' => 'Psalm twenty-three 1.'],
            ['chapter' => 23, 'number' => 2, 'text' => 'Psalm twenty-three 2.'],
        ],
        'in_library' => false,
    ])->and($this->user->units()->count())->toBe(0);
});

test('the preview says when it is all in the library already', function () {
    $this->post(route('library.store'), ['references' => 'Psalm 23:1', 'translation_id' => $this->kjv->id]);

    expect(preview('Psalm 23:1')['in_library'])->toBeTrue()
        ->and(preview('Psalm 23:1-2')['in_library'])->toBeFalse();
});

test('a description and a mistake are told apart', function () {
    expect(preview('armor of God'))->toBe(['status' => 'description'])
        ->and(preview('Romans 99'))->toBe(['status' => 'invalid', 'message' => '“Romans 99”: Romans has 16 chapters.']);
});

test('a long passage is counted but its text is not sent', function () {
    $preview = preview('Psalm 119');

    expect($preview['verse_count'])->toBe(176)
        ->and($preview['verses'])->toBeNull();
});

test('the preview is only for signed-in users', function () {
    auth()->logout();

    $this->getJson(route('library.preview', ['references' => 'Psalm 23', 'translation_id' => $this->kjv->id]))
        ->assertUnauthorized();
});

test('adding to learn now goes straight to learning the new verses', function () {
    $this->post(route('library.store'), ['references' => 'Psalm 23:1', 'translation_id' => $this->kjv->id]);
    $first = $this->user->units()->sole();
    $first->reviewState()->save(new ReviewState([
        'user_id' => $this->user->id, 'stability' => 1.0, 'difficulty' => 5.0, 'interval_days' => 1,
        'last_reviewed_on' => '2026-01-01', 'due_on' => '2026-01-02', 'reviews' => 1,
    ]));

    $this->post(route('library.store'), ['references' => 'Psalm 23:1-3', 'translation_id' => $this->kjv->id, 'after' => 'learn'])
        ->assertRedirect(route('learn.show', ['units' => $this->user->units()->where('verse', '>', 1)->orderBy('verse')->pluck('id')->all()]));
});

test('learning now something already started learns it again', function () {
    $this->post(route('library.store'), ['references' => 'Psalm 23:1', 'translation_id' => $this->kjv->id]);
    Unit::query()->sole()->reviewState()->save(new ReviewState([
        'user_id' => $this->user->id, 'stability' => 1.0, 'difficulty' => 5.0, 'interval_days' => 1,
        'last_reviewed_on' => '2026-01-01', 'due_on' => '2026-01-02', 'reviews' => 1,
    ]));

    $this->post(route('library.store'), ['references' => 'Psalm 23:1', 'translation_id' => $this->kjv->id, 'after' => 'learn'])
        ->assertRedirect(route('learn.show', ['units' => [Unit::query()->sole()->id]]));
});

test('learning now across chapters goes to the library instead', function () {
    $this->post(route('library.store'), ['references' => 'Psalm 23:6–24:1', 'translation_id' => $this->kjv->id, 'after' => 'learn'])
        ->assertRedirect(route('library.index'));
});
