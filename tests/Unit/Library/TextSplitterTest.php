<?php

use App\Library\TextSplitter;

function split_text(string $text): array
{
    return (new TextSplitter)->split($text);
}

test('question and answer pairs become prompts and text', function (string $text) {
    expect(split_text($text)['sections'][0]['units'])->toBe([
        ['prompt' => 'What is the chief end of man?', 'recitation_text' => 'To glorify God.'],
        ['prompt' => 'What rule hath God given?', 'recitation_text' => 'The word of God.'],
    ]);
})->with([
    'numbered with periods' => ["Q. 1. What is the chief end of man?\nA. To glorify God.\n\nQ. 2. What rule hath God given?\nA. The word of God."],
    'colons' => ["Q: What is the chief end of man?\nA: To glorify God.\nQ: What rule hath God given?\nA: The word of God."],
    'compact numbers' => ["Q1: What is the chief end of man?\nA1: To glorify God.\nQ2: What rule hath God given?\nA2: The word of God."],
    'words' => ["Question 1: What is the chief end of man?\nAnswer: To glorify God.\nQuestion 2: What rule hath God given?\nAnswer: The word of God."],
    'bold labels' => ["**Q. 1.** What is the chief end of man?\n**A.** To glorify God.\n**Q. 2.** What rule hath God given?\n**A.** The word of God."],
]);

test('wrapped questions and answers stay together', function () {
    expect(split_text("Q. What is\nthe chief end?\nA. To glorify God\nand enjoy him.")['sections'][0]['units'])->toBe([
        ['prompt' => 'What is the chief end?', 'recitation_text' => 'To glorify God and enjoy him.'],
    ]);
});

test('a question with no answer is kept for the user to fill in', function () {
    expect(split_text("Q. First?\nA. One.\nQ. Second?")['sections'][0]['units'][1])
        ->toBe(['prompt' => 'Second?', 'recitation_text' => '']);
});

test('a sentence starting with the word A is not an answer', function () {
    expect(split_text("A man went out\n\nQ is a letter")['sections'][0]['units'])->toBe([
        ['prompt' => null, 'recitation_text' => 'A man went out'],
        ['prompt' => null, 'recitation_text' => 'Q is a letter'],
    ]);
});

test('list items become units without their markers', function (string $text) {
    expect(array_column(split_text($text)['sections'][0]['units'], 'recitation_text'))
        ->toBe(['I believe in God', 'And in Jesus Christ']);
})->with([
    'numbers' => ["1. I believe in God\n2. And in Jesus Christ"],
    'parentheses' => ["1) I believe in God\n2) And in Jesus Christ"],
    'bullets' => ["- I believe in God\n- And in Jesus Christ"],
    'wrapped' => ["1. I believe\nin God\n2. And in\nJesus Christ"],
]);

test('a single numbered line is not a list', function () {
    expect(split_text('1. Only this')['sections'][0]['units'][0]['recitation_text'])->toBe('1. Only this');
});

test('blank lines separate paragraphs, and single line breaks do not', function () {
    expect(array_column(split_text("First line\nstill first\n\n\nSecond")['sections'][0]['units'], 'recitation_text'))
        ->toBe(['First line still first', 'Second']);
});

test('text with no breaks is one unit', function () {
    expect(split_text('I believe in God the Father Almighty')['sections'][0]['units'])->toHaveCount(1);
});

test('Windows line endings and a byte order mark are handled', function () {
    expect(array_column(split_text("\u{FEFF}One\r\n\r\nTwo")['sections'][0]['units'], 'recitation_text'))
        ->toBe(['One', 'Two']);
});

test('headings start sections, and a lone top heading names the document', function () {
    $result = split_text("# The Catechism\n\n## Part One\n\nFirst\n\n## Part Two\n\nSecond");

    expect($result['title'])->toBe('The Catechism')
        ->and(array_column($result['sections'], 'title'))->toBe(['Part One', 'Part Two']);
});

test('several top headings are all sections', function () {
    $result = split_text("# One\nFirst\n# Two\nSecond");

    expect($result['title'])->toBeNull()
        ->and(array_column($result['sections'], 'title'))->toBe(['One', 'Two']);
});

test('text before the first heading is an untitled section, and empty sections are dropped', function () {
    $result = split_text("Intro\n\n## Empty\n\n## Full\n\nBody");

    expect(array_column($result['sections'], 'title'))->toBe([null, 'Full']);
});

test('each section picks its own pattern', function () {
    $result = split_text("## Questions\nQ. Why?\nA. Because.\n## List\n1. One\n2. Two");

    expect($result['sections'][0]['units'][0]['prompt'])->toBe('Why?')
        ->and($result['sections'][1]['units'])->toHaveCount(2);
});

test('emphasis and quote markers are removed, but other punctuation stays', function () {
    expect(split_text('> *Grace* to you, and **peace**: 2*3 stays')['sections'][0]['units'][0]['recitation_text'])
        ->toBe('Grace to you, and peace: 2*3 stays');
});

test('empty text proposes nothing', function (string $text) {
    expect(split_text($text))->toBe(['title' => null, 'sections' => []]);
})->with(['', "  \n\n  "]);
