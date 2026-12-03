<?php

use App\Bible\Book;
use App\Models\Document;
use App\Models\Section;
use App\Models\Translation;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('a scripture unit is identified by translation and reference, and prompts with the reference', function () {
    $unit = Unit::factory()->scripture(Book::John, 3, 16)->create();

    expect($unit->isScripture())->toBeTrue()
        ->and($unit->book)->toBe(Book::John)
        ->and($unit->promptText())->toBe('John 3:16')
        ->and($unit->recitation_text)->toBeNull();
});

test('a user cannot have the same verse in the same translation twice', function () {
    $user = User::factory()->create();
    $kjv = Translation::factory()->create();

    Unit::factory()->scripture(Book::John, 3, 16, $kjv)->for($user)->create();
    Unit::factory()->scripture(Book::John, 3, 16, $kjv)->for($user)->create();
})->throws(QueryException::class);

test('the same verse in two translations is two separate units', function () {
    $user = User::factory()->create();

    Unit::factory()->scripture(Book::John, 3, 16)->for($user)->create();
    Unit::factory()->scripture(Book::John, 3, 16)->for($user)->create();

    expect($user->units()->count())->toBe(2);
});

test('a custom unit prompts with its own prompt, never its recitation text', function () {
    $unit = Unit::factory()->create([
        'prompt' => 'What is the chief end of man?',
        'recitation_text' => 'Man’s chief end is to glorify God, and to enjoy him forever.',
    ]);

    expect($unit->isScripture())->toBeFalse()
        ->and($unit->promptText())->toBe('What is the chief end of man?');
});

test('a document lists its units in section then unit order', function () {
    $document = Document::factory()->create();
    $second = Section::factory()->for($document)->create(['position' => 2]);
    $first = Section::factory()->for($document)->create(['position' => 1]);

    Unit::factory()->for($second)->create(['position' => 1, 'recitation_text' => 'C']);
    Unit::factory()->for($first)->create(['position' => 2, 'recitation_text' => 'B']);
    Unit::factory()->for($first)->create(['position' => 1, 'recitation_text' => 'A']);

    expect($document->units->pluck('recitation_text')->all())->toBe(['A', 'B', 'C'])
        ->and($document->units->pluck('user_id')->unique()->all())->toBe([$document->user_id]);
});

test('deleting an account deletes all of its library data', function () {
    $user = User::factory()->create();
    $kjv = Translation::factory()->create();
    Unit::factory()->scripture(Book::John, 3, 16, $kjv)->for($user)->create();
    $section = Section::factory()->for(Document::factory()->for($user))->create();
    Unit::factory()->for($section)->create();

    $other = Unit::factory()->scripture(Book::John, 3, 16, $kjv)->create();

    $user->delete();

    expect(Unit::pluck('id')->all())->toBe([$other->id])
        ->and(Document::count())->toBe(0)
        ->and(Section::count())->toBe(0)
        ->and(Translation::count())->toBeGreaterThan(0);
});
