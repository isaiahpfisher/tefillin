<?php

use App\Bible\Book;
use App\Enums\Strictness;
use App\Grading\GradingSettings;
use App\Grading\GradingSettingsResolver;
use App\Models\Collection;
use App\Models\Document;
use App\Models\Passage;
use App\Models\Section;
use App\Models\Translation;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create(['strictness' => Strictness::Standard, 'threshold' => 90]);
    $this->kjv = Translation::factory()->create();
    $this->unit = Unit::factory()->scripture(Book::Romans, 8, 28, $this->kjv)->for($this->user)->create();
    $this->resolver = app(GradingSettingsResolver::class);
});

function collectionWith(User $user, Strictness $strictness, int $threshold): Collection
{
    return Collection::factory()->for($user)->create(['strictness' => $strictness, 'threshold' => $threshold]);
}

function expectSettings(GradingSettings $settings, Strictness $strictness, int $threshold): void
{
    expect($settings->strictness)->toBe($strictness)
        ->and($settings->threshold)->toBe($threshold);
}

test('items in no collection use the user defaults', function () {
    expectSettings($this->resolver->forUnit($this->unit), Strictness::Standard, 90);
});

test('a unit directly in a collection uses that collection', function () {
    collectionWith($this->user, Strictness::Verbatim, 97)->units()->attach($this->unit);

    expectSettings($this->resolver->forUnit($this->unit), Strictness::Verbatim, 97);
});

test('a unit inherits collections through a passage that contains it', function () {
    $passage = Passage::factory()->for($this->user)->for($this->kjv)->create();
    $passage->units()->attach($this->unit, ['position' => 1]);
    collectionWith($this->user, Strictness::Verbatim, 92)->passages()->attach($passage);

    expectSettings($this->resolver->forUnit($this->unit), Strictness::Verbatim, 92);
});

test('a custom unit inherits collections through its document', function () {
    $section = Section::factory()->for(Document::factory()->for($this->user))->create();
    $unit = Unit::factory()->for($section)->create();
    collectionWith($this->user, Strictness::Verbatim, 99)->documents()->attach($section->document);

    expectSettings($this->resolver->forUnit($unit), Strictness::Verbatim, 99);
});

test('in the due queue the strictest level and highest threshold win independently', function () {
    collectionWith($this->user, Strictness::Verbatim, 90)->units()->attach($this->unit);
    collectionWith($this->user, Strictness::Standard, 98)->units()->attach($this->unit);

    expectSettings($this->resolver->forUnit($this->unit), Strictness::Verbatim, 98);
});

test('practicing from a collection uses that collection even if another is stricter', function () {
    $lenient = collectionWith($this->user, Strictness::Standard, 85);
    $lenient->units()->attach($this->unit);
    collectionWith($this->user, Strictness::Verbatim, 99)->units()->attach($this->unit);

    expectSettings($this->resolver->forUnit($this->unit, practicingFrom: $lenient), Strictness::Standard, 85);
});

test('collections that do not contain the item are ignored', function () {
    collectionWith($this->user, Strictness::Verbatim, 99)
        ->units()->attach(Unit::factory()->scripture(Book::Romans, 8, 29, $this->kjv)->for($this->user)->create());

    expectSettings($this->resolver->forUnit($this->unit), Strictness::Standard, 90);
});

test('a passage uses its own collections, not those of its individual units', function () {
    $passage = Passage::factory()->for($this->user)->for($this->kjv)->create();
    $passage->units()->attach($this->unit, ['position' => 1]);
    collectionWith($this->user, Strictness::Verbatim, 99)->units()->attach($this->unit);

    expectSettings($this->resolver->forPassage($passage), Strictness::Standard, 90);

    collectionWith($this->user, Strictness::Verbatim, 93)->passages()->attach($passage);

    expectSettings($this->resolver->forPassage($passage), Strictness::Verbatim, 93);
});

test('collections store items with short morph names and drop memberships when an item is deleted', function () {
    $collection = collectionWith($this->user, Strictness::Standard, 95);
    $collection->units()->attach($this->unit, ['position' => 1]);

    expect(DB::table('collection_items')->value('item_type'))->toBe('unit');

    $this->unit->delete();

    expect(DB::table('collection_items')->count())->toBe(0);
});

test('thresholds outside 1–100 are rejected', function (int $threshold) {
    new GradingSettings(Strictness::Standard, $threshold);
})->with([0, 101])->throws(InvalidArgumentException::class);
