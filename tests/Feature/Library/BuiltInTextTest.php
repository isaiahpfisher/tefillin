<?php

use App\Enums\Strictness;
use App\Grading\GradingSettings;
use App\Grading\Normalizer;
use App\Grading\RecitationGrader;
use App\Library\AddBuiltInText;
use App\Library\BuiltInText;
use App\Library\UnitText;
use App\Models\Document;
use App\Models\Passage;
use App\Models\Unit;
use App\Models\User;
use App\Recitation\SpokenPrompt;
use App\Scheduling\DueToday;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
});

/**
 * @param  list<mixed>|null  $questions
 */
function addText(BuiltInText $text, ?array $questions = null)
{
    return test()->post(route('built-in-texts.store'), ['text' => $text->value, 'questions' => $questions]);
}

test('every text is complete, numbered from 1, and can be graded', function (BuiltInText $text, int $count) {
    expect(array_keys($text->items()))->toBe(range(1, $count))
        ->and($text->item(0))->toBeNull()
        ->and($text->item($count + 1))->toBeNull();

    foreach ($text->items() as $item) {
        expect(app(Normalizer::class)->tokens($item['text'], Strictness::Standard))->not->toBeEmpty()
            ->and($item['prompt'] !== null)->toBe($text->hasQuestions())
            // Notes and typos from the sources, and spellings a transcriber wouldn't write.
            ->and("{$item['prompt']} {$item['text']}")->not->toMatch('/[\[\]\'"]|--|\s{2}|\bfor ever\b|\bthy self\b|\bcan not\b|\bany thing\b|\bevery one\b(?! do)/i');
    }
})->with([
    'Apostles’' => [BuiltInText::ApostlesCreed, 3],
    'Nicene' => [BuiltInText::NiceneCreed, 5],
    'Athanasian' => [BuiltInText::AthanasianCreed, 44],
    'Chalcedonian' => [BuiltInText::ChalcedonianDefinition, 8],
    'catechism' => [BuiltInText::ShorterCatechism, 107],
]);

test('questions have their usual numbers', function () {
    $text = BuiltInText::ShorterCatechism;

    expect($text->item(1)['prompt'])->toBe('What is the chief end of man?')
        ->and($text->item(14)['text'])->toBe('Sin is any want of conformity unto, or transgression of, the law of God.')
        ->and($text->item(98)['prompt'])->toBe('What is prayer?')
        ->and($text->item(107)['prompt'])->toBe('What doth the conclusion of the Lord’s Prayer teach us?');
});

test('no answer is mistaken for its question, and reading a question aloud is ignored', function () {
    $prompts = app(SpokenPrompt::class);
    $words = fn (string $text) => array_column(app(Normalizer::class)->tokens($text, Strictness::Verbatim), 'key');

    foreach (BuiltInText::ShorterCatechism->items() as $number => ['prompt' => $question, 'text' => $answer]) {
        expect($prompts->split($answer, $question, $answer)[0])->toBe('', "Question {$number}")
            ->and($words($prompts->split("{$question} {$answer}", $question, $answer)[1]))->toBe($words($answer), "Question {$number}");
    }
});

test('a perfect recitation is graded as perfect, word for word', function (BuiltInText $text) {
    $settings = new GradingSettings(Strictness::Verbatim, 95);
    $grader = app(RecitationGrader::class);
    $texts = array_column($text->items(), 'text');
    // As a transcriber might write it.
    $said = array_map(fn (string $item) => mb_strtolower((string) preg_replace('/[^\p{L}\s’-]/u', '', $item)), $texts);

    // Questions are answered one at a time, and a creed is recited straight through.
    $graded = $text->hasQuestions()
        ? $grader->gradeAnswers($texts, $said, $settings)
        : $grader->gradePassage($texts, implode(' ', $said), $settings);

    expect($graded->passage->accuracy)->toBe(100.0)
        ->and($graded->skippedUnits)->toBe([])
        ->and($graded->outOfOrderUnits)->toBe([]);

    foreach ($graded->units as $unit) {
        expect($unit->accuracy)->toBe(100.0);
    }
})->with(BuiltInText::cases());

test('a creed is added whole, as a passage, without copying its words', function () {
    addText(BuiltInText::NiceneCreed)->assertSessionHasNoErrors()->assertRedirect();

    $document = Document::sole();
    $passage = Passage::sole();

    expect($document->title)->toBe('The Nicene Creed')
        ->and($document->user_id)->toBe($this->user->id)
        ->and($passage->label())->toBe('The Nicene Creed')
        ->and($passage->units->pluck('item_number')->all())->toBe(range(1, 5))
        ->and(DB::table('units')->whereNotNull('prompt')->orWhereNotNull('recitation_text')->exists())->toBeFalse()
        ->and(app(UnitText::class)->for($passage->units[0]))->toStartWith('I believe in one God');
});

test('questions are added one by one, in any order, with no sections or passages', function () {
    addText(BuiltInText::ShorterCatechism, [21])->assertSessionHasNoErrors();
    addText(BuiltInText::ShorterCatechism, [4, 1, 21])->assertSessionHasNoErrors();

    $document = Document::sole();

    expect($document->units()->pluck('item_number')->all())->toBe([1, 4, 21])
        ->and($document->sections()->sole()->title)->toBeNull()
        ->and(Passage::count())->toBe(0)
        ->and(DB::table('units')->whereNotNull('prompt')->orWhereNotNull('recitation_text')->exists())->toBeFalse();

    $this->get(route('built-in-texts.index'))->assertInertia(fn (Assert $page) => $page
        ->component('library/texts')
        ->has('texts', count(BuiltInText::cases()))
        ->where('texts.0.questions', [])
        ->where('texts.0.document_id', null)
        ->where('texts.4.document_id', $document->id)
        ->has('texts.4.questions', 107)
        ->where('texts.4.questions.0', ['number' => 1, 'question' => 'What is the chief end of man?', 'added' => true])
        ->where('texts.4.questions.1.added', false)
        ->where('texts.4.questions.20.added', true));

    $this->get(route('documents.show', $document))->assertInertia(fn (Assert $page) => $page
        ->where('built_in', true)
        ->where('has_more', true)
        ->has('sections', 1)
        ->where('sections.0.passage', null)
        ->where('sections.0.units.1.question_number', 4)
        ->where('sections.0.units.1.prompt', 'What is God?')
        ->where('sections.0.units.1.text', fn (string $text) => str_starts_with($text, 'God is a Spirit')));
});

test('all the questions can be added at once, keeping any already there', function () {
    addText(BuiltInText::ShorterCatechism, [50]);
    $id = Unit::sole()->id;

    addText(BuiltInText::ShorterCatechism);

    $document = Document::sole();

    expect($document->units()->pluck('item_number')->all())->toBe(range(1, 107))
        ->and(Unit::where('item_number', 50)->sole()->id)->toBe($id)
        ->and(Passage::count())->toBe(0);

    $this->get(route('documents.show', $document))->assertInertia(fn (Assert $page) => $page->where('has_more', false));
});

test('due questions are reviewed together only when they are next to each other', function () {
    addText(BuiltInText::ShorterCatechism, [1, 2, 4]);

    foreach (Unit::all() as $unit) {
        $unit->reviewState()->create([
            'user_id' => $this->user->id,
            'stability' => 1.0,
            'difficulty' => 5.0,
            'interval_days' => 1,
            'last_reviewed_on' => '2026-01-01',
            'due_on' => '2026-01-02',
            'reviews' => 1,
        ]);
    }

    expect(array_column(app(DueToday::class)->for($this->user), 'title'))->toBe([
        'What is the chief end of man? + 1 more',
        'What is God?',
    ]);
});

test('a collection shows when the first of the questions is due', function () {
    $document = app(AddBuiltInText::class)($this->user, BuiltInText::ShorterCatechism, [1, 2]);
    Unit::where('item_number', 2)->sole()->reviewState()->create([
        'user_id' => $this->user->id,
        'stability' => 1.0,
        'difficulty' => 5.0,
        'interval_days' => 1,
        'last_reviewed_on' => '2026-01-01',
        'due_on' => '2026-01-02',
        'reviews' => 1,
    ]);

    $collection = $this->user->collections()->create(['name' => 'Catechism', 'strictness' => Strictness::Standard, 'threshold' => 95]);
    $this->post(route('collections.add-document', $collection), ['document_id' => $document->id]);

    $this->get(route('collections.show', $collection))->assertInertia(fn (Assert $page) => $page
        ->has('items.0.sections', 1)
        ->where('items.0.sections.0.item_count', 2)
        ->where('items.0.sections.0.is_due', true));
});

test('adding a text again changes nothing, and restores it if it was archived', function () {
    addText(BuiltInText::NiceneCreed);
    $ids = Unit::pluck('id')->all();

    addText(BuiltInText::NiceneCreed);
    $this->post(route('library-items.archive', ['document', Document::sole()->id]));

    $this->get(route('built-in-texts.index'))->assertInertia(fn (Assert $page) => $page->where('texts.1.document_id', null));
    $this->get(route('library.index'))->assertInertia(fn (Assert $page) => $page->where('archived.0.detail', 'Creed'));

    addText(BuiltInText::NiceneCreed);

    expect(Document::sole()->archived_at)->toBeNull()
        ->and(Unit::active()->pluck('id')->all())->toBe($ids)
        ->and(Passage::active()->count())->toBe(1);
});

test('a text can be deleted and added again, and each user has their own', function () {
    addText(BuiltInText::ApostlesCreed);
    $this->delete(route('library-items.destroy', ['document', Document::sole()->id]));

    expect(Unit::count())->toBe(0);

    addText(BuiltInText::ApostlesCreed);
    app(AddBuiltInText::class)(User::factory()->create(), BuiltInText::ApostlesCreed);

    expect(Document::count())->toBe(2)->and(Unit::count())->toBe(6);
});

test('a built-in text can not be edited, and its collection row says so', function () {
    addText(BuiltInText::ApostlesCreed);
    $document = Document::sole();

    $this->get(route('documents.edit', $document))->assertNotFound();
    $this->patch(route('documents.update', $document), [
        'title' => 'Mine',
        'sections' => [['units' => [['recitation_text' => 'Other words']]]],
    ])->assertNotFound();

    expect($document->fresh()->title)->toBe('The Apostles’ Creed')->and($document->units()->count())->toBe(3);

    $collection = $this->user->collections()->create(['name' => 'Creeds', 'strictness' => Strictness::Standard, 'threshold' => 95]);
    $this->post(route('collections.add-document', $collection), ['document_id' => $document->id]);

    $this->get(route('collections.show', $collection))->assertInertia(fn (Assert $page) => $page
        ->where('items.0.detail', 'Creed')
        ->where('items.0.can_edit', false));
});

test('built-in and custom texts are told apart in the library', function () {
    addText(BuiltInText::ApostlesCreed);
    Document::factory()->for($this->user)->create(['title' => 'A prayer']);

    $this->get(route('library.index'))->assertInertia(fn (Assert $page) => $page
        ->where('documents.0.built_in', false)
        ->where('documents.1.built_in', true)
        ->where('documents.1.items', 3));
});

test('only real texts and questions can be added, by someone logged in', function () {
    $this->post(route('built-in-texts.store'), ['text' => 'made-up-creed'])->assertSessionHasErrors('text');
    addText(BuiltInText::ShorterCatechism, [])->assertSessionHasErrors('questions');
    addText(BuiltInText::ShorterCatechism, [1, 108])->assertSessionHasErrors('questions.1');
    addText(BuiltInText::AthanasianCreed, [3])->assertSessionHasErrors('questions');

    expect(Document::count())->toBe(0);

    auth()->logout();

    $this->get(route('built-in-texts.index'))->assertRedirect(route('login'));
    addText(BuiltInText::ApostlesCreed)->assertRedirect(route('login'));
});
