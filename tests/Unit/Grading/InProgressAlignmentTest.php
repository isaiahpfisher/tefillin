<?php

use App\Enums\Strictness;
use App\Grading\Aligner;
use App\Grading\GradingSettings;
use App\Grading\Normalizer;
use App\Grading\RecitationGrader;
use App\Grading\RecitationRules;
use App\Recitation\LiveFeedback;

const PHILIPPIANS_4_4 = ['Rejoice in the Lord alway: and again I say, Rejoice.'];

const JOHN_1_1 = ['In the beginning was the Word, and the Word was with God, and the Word was God.'];

const PSALM_8 = [
    'O LORD our Lord, how excellent is thy name in all the earth! who hast set thy glory above the heavens.',
    'Out of the mouth of babes and sucklings hast thou ordained strength because of thine enemies, that thou mightest still the enemy and the avenger.',
    'O LORD our Lord, how excellent is thy name in all the earth!',
];

/**
 * @param  non-empty-list<string>  $texts
 * @return array{int, int, list<string>} The user's place, the length of the text, and what's shown.
 */
function liveProgress(array $texts, string $said, Strictness $strictness = Strictness::Standard): array
{
    $normalizer = new Normalizer;
    $passage = (new RecitationGrader($normalizer, new Aligner, new RecitationRules($normalizer)))
        ->gradePassage($texts, $said, new GradingSettings($strictness, 95), inProgress: true)
        ->passage;

    return [
        LiveFeedback::position($passage),
        $passage->targetWords,
        array_map(fn (array $judgment) => $judgment['text'] ?? '[gap]', LiveFeedback::judgments($passage)),
    ];
}

test('repeated words are matched where they were said, not at the end', function (array $texts, string $said, Strictness $strictness) {
    [$position, $length, $shown] = liveProgress($texts, $said, $strictness);

    expect($position)->toBe(count(explode(' ', $said)))
        ->and($position)->toBeLessThan($length)
        ->and($shown)->not->toContain('[gap]');
})->with([
    'Philippians 4:4' => [PHILIPPIANS_4_4, 'Rejoice'],
    'John 1:1' => [JOHN_1_1, 'In the beginning was the Word and the Word was with God'],
    'Psalm 8' => [PSALM_8, 'O Lord our Lord how excellent is thy name in all the earth'],
])->with([Strictness::Standard, Strictness::Verbatim]);

test('the end is still reached', function (array $texts, string $said) {
    [$position, $length] = liveProgress($texts, $said);

    expect($position)->toBe($length);
})->with([
    'word perfect' => [PHILIPPIANS_4_4, PHILIPPIANS_4_4[0]],
    'a whole passage' => [PSALM_8, implode(' ', PSALM_8)],
    'a wrong last word' => [['For God so loved the world'], 'For God so loved the word'],
    'a skipped verse' => [PSALM_8, PSALM_8[0].' '.PSALM_8[2]],
]);

test('a skipped word still shows a gap', function () {
    expect(liveProgress(JOHN_1_1, 'In the beginning the Word and')[2])
        ->toBe(['In', 'the', 'beginning', '[gap]', 'the', 'Word', 'and']);
});
