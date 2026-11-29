<?php

use App\Enums\Strictness;
use App\Grading\Normalizer;
use App\Recitation\SpokenPrompt;

const CHIEF_END = ['What is the chief end of man?', 'Man’s chief end is to glorify God, and to enjoy him forever.'];

const RULE = ['What rule hath God given to direct us how we may glorify and enjoy him?', 'The Word of God is the only rule to direct us how we may glorify and enjoy him.'];

const PERSONS = ['How many persons are there in the Godhead?', 'There are three persons in the Godhead.'];

function afterPrompt(string $said, array $card, bool $inProgress = false): string
{
    return (new SpokenPrompt(new Normalizer))->split($said, $card[0], $card[1], $inProgress)[1];
}

test('a question read aloud is removed, and the answer is kept', function (string $said, array $card, string $answer) {
    expect(afterPrompt($said, $card))->toBe($answer);
})->with([
    'word for word' => ['What is the chief end of man? Man’s chief end', CHIEF_END, "Man's chief end"],
    'a word misheard' => ['what rule has God given to direct us how we may glorify and enjoy him the word of God', RULE, 'the word of God'],
    'a word left out' => ['how many persons are in the Godhead there are three persons', PERSONS, 'there are three persons'],
    'nothing after it' => ['What is the chief end of man', CHIEF_END, ''],
]);

test('answers are never taken for the question', function (string $said, array $card) {
    expect(afterPrompt($said, $card))->toBe($said)
        ->and(afterPrompt($said, $card, inProgress: true))->toBe($said);
})->with([
    'the answer' => ['Man is to glorify God', CHIEF_END],
    'an answer with words from the question' => ['There are three persons in the Godhead', PERSONS],
    'an answer that ends like the question' => ['the only rule to direct us how we may glorify and enjoy him', RULE],
    'a wrong answer' => ['The Bible tells us about God and how to live', RULE],
    'an answer that starts with its question' => ['The Lord is my shepherd I shall not want', ['The Lord is my shepherd', 'The Lord is my shepherd; I shall not want.']],
    'no question' => ['The Lord is my shepherd', [null, 'The Lord is my shepherd.']],
    'silence' => ['', CHIEF_END],
]);

test('partway through the question, nothing has been answered yet', function () {
    expect(afterPrompt('What is the', CHIEF_END, inProgress: true))->toBe('')
        // Once they've stopped, that's all they said.
        ->and(afterPrompt('What is the', CHIEF_END))->toBe('What is the')
        ->and(afterPrompt('Man’s chief', CHIEF_END, inProgress: true))->toBe('Man’s chief');
});

test('no words are lost: the question is kept apart from the answer', function (string $said, array $card) {
    $words = fn (string $text) => array_column((new Normalizer)->tokens($text, Strictness::Verbatim), 'key');

    foreach ([true, false] as $inProgress) {
        [$question, $answer] = (new SpokenPrompt(new Normalizer))->split($said, $card[0], $card[1], $inProgress);

        expect($words("{$question} {$answer}"))->toBe($words($said));
    }
})->with([
    ['What is the chief end of man? Man’s chief end', CHIEF_END],
    ['What is the', CHIEF_END],
    ['what rule has God given to direct us how we may glorify and enjoy him the word of God', RULE],
    ['There are three persons', PERSONS],
]);
