<?php

use App\Bible\Book;
use App\Grading\Judge\NoteKind;
use App\Grading\Judge\Verdict;
use App\Grading\WordForWord;
use App\Models\Unit;

const WFW_JOHN_3_16 = 'For God so loved the world, that he gave his only begotten Son, that whosoever believeth in him should not perish, but have everlasting life.';
const WFW_JOHN_3_17 = 'For God sent not his Son into the world to condemn the world; but that the world through him might be saved.';

function wordForWord(string|array $said, array $texts = [WFW_JOHN_3_16], ?string $prompt = null): array
{
    $units = array_map(fn (int $verse) => (new Unit)->forceFill(['book' => Book::John, 'chapter' => 3, 'verse' => $verse, 'prompt' => $prompt]), range(16, 15 + count($texts)));

    return app(WordForWord::class)->judge($units, $texts, $said);
}

/**
 * @return list<array{string, string, string, bool}> Each note's kind, reference, what was said, and whether it counts.
 */
function noted(Verdict $verdict): array
{
    return array_map(fn ($note) => [$note->kind->value, $note->reference, $note->said, $note->counts], $verdict->notes);
}

test('every word as written scores 100', function (string $said) {
    $verdict = wordForWord($said)[0];

    expect($verdict->score)->toBe(100)
        ->and($verdict->notes)->toBe([])
        ->and($verdict->summary)->toBe('Word for word.');
})->with([
    'plain' => 'for god so loved the world that he gave his only begotten son that whosoever believeth in him should not perish but have everlasting life',
    'with the reference and a word the transcriber misheard' => 'John 3:16. For God so loved the world, that he gave his only begotten sun, that whosoever believeth in him should not perish, but have everlasting life.',
]);

test('modern English and other words with the same meaning count', function () {
    $verdict = wordForWord('for god so loved the world that he gave his only begotten son that whoever believes in him should not perish but have eternal life')[0];

    expect($verdict->score)->toBe(88)
        ->and(noted($verdict))->toBe([
            ['changed', 'whosoever believeth', 'whoever believes', true],
            ['changed', 'everlasting', 'eternal', true],
        ])
        ->and($verdict->summary)->toBe('3 words to fix: 3 changed.');
});

test('missing words count, and starting over is free', function () {
    $verdict = wordForWord('for god so for god so loved the world that he gave his son that whosoever believeth in him should perish but have everlasting life')[0];

    expect(noted($verdict))->toBe([
        ['added', 'so', 'for god so', false],
        ['missed', 'only begotten', '', true],
        ['missed', 'not', '', true],
    ])->and($verdict->score)->toBe(88);
});

test('an added word counts, placed after the word before it', function () {
    $verdict = wordForWord('for god so very loved the world that he gave his only begotten son that whosoever believeth in him should not perish but have everlasting life')[0];

    expect(noted($verdict))->toBe([['added', 'so', 'very', true]])
        ->and($verdict->notes[0]->context)->toBe('God so loved');
});

test('each note can be found in the text', function () {
    $verdict = wordForWord('for god so loved the world that he gave his only son that whosoever believeth in him should not perish but have everlasting life')[0];

    foreach ($verdict->notes as $note) {
        expect(WFW_JOHN_3_16)->toContain($note->context)
            ->and($note->context)->toContain($note->reference);
    }
});

test('verses recited together are each graded on their own', function () {
    $verdicts = wordForWord('for god so loved the world that he gave his only begotten son that whosoever believeth in him should not perish but have everlasting life', [WFW_JOHN_3_16, WFW_JOHN_3_17]);

    expect($verdicts[0]->score)->toBe(100)
        ->and($verdicts[1]->score)->toBe(0)
        ->and($verdicts[1]->said)->toBe('')
        ->and($verdicts[1]->summary)->toBe('Not recited.')
        ->and($verdicts[1]->notes[0]->kind)->toBe(NoteKind::Missed);
});

test('a card’s question read aloud is free', function () {
    $verdict = wordForWord(['What is God? God is a Spirit.'], ['God is a Spirit.'], 'What is God?')[0];

    expect($verdict->score)->toBe(100)
        ->and($verdict->notes)->toBe([]);
});
