<?php

use App\Grading\Judge\CohereJudge;
use App\Grading\Judge\JudgingFailed;
use App\Grading\Judge\NoteKind;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * @param  array<string, mixed>  $output
 * @return array<string, mixed>
 */
function cohereReply(array $output, string $finishReason = 'COMPLETE'): array
{
    return [
        'id' => 'chat_1',
        'finish_reason' => $finishReason,
        'message' => ['role' => 'assistant', 'content' => [
            ['type' => 'thinking', 'thinking' => 'Comparing the words.'],
            ['type' => 'text', 'text' => json_encode($output)],
        ]],
        'usage' => ['tokens' => ['input_tokens' => 10, 'output_tokens' => 10]],
    ];
}

function cohereJudge(): CohereJudge
{
    return new CohereJudge('co-test', 'command-a-plus-05-2026', 30);
}

$verse = ['label' => 'John 3:16 (KJV)', 'text' => 'For God so loved the world, that he gave his only begotten Son.'];

test('it sends the instructions, the text and transcript, and the schema', function () use ($verse) {
    Http::fake(['api.cohere.com/*' => Http::response(cohereReply(['items' => [
        ['index' => 1, 'said' => 'for god so loved the world', 'score' => 100, 'summary' => 'Perfect.', 'notes' => []],
    ]]))]);

    cohereJudge()->judge([$verse], 'for god so loved the world');

    Http::assertSent(function (Request $request) {
        return $request->url() === 'https://api.cohere.com/v2/chat'
            && $request->hasHeader('Authorization', 'Bearer co-test')
            && $request['model'] === 'command-a-plus-05-2026'
            && $request['messages'][0]['role'] === 'system'
            && str_contains($request['messages'][0]['content'], '## Worked examples')
            && str_starts_with($request['messages'][1]['content'], "<items>\n<item index=\"1\" label=\"John 3:16 (KJV)\">")
            && $request['response_format']['type'] === 'json_object'
            && $request['response_format']['schema']['required'] === ['items'];
    });
});

test('it reads a verdict for each item from the text, ignoring thinking', function () use ($verse) {
    Http::fake(['api.cohere.com/*' => Http::response(cohereReply(['items' => [
        ['index' => 2, 'said' => '', 'score' => 0, 'summary' => 'Not said.', 'notes' => []],
        ['index' => 1, 'said' => 'for god so loved the world', 'score' => 90, 'summary' => 'Close!', 'notes' => [
            ['kind' => 'missed', 'reference' => 'only begotten Son', 'context' => 'his only begotten Son', 'said' => '', 'counts' => true, 'note' => 'Not said'],
        ]],
    ]]))]);

    $verdicts = cohereJudge()->judge([$verse, $verse], 'for god so loved the world');

    expect($verdicts)->toHaveCount(2)
        ->and($verdicts[0]->score)->toBe(90)
        ->and($verdicts[0]->notes[0]->kind)->toBe(NoteKind::Missed)
        ->and($verdicts[1]->score)->toBe(0);
});

test('a missing item, unreadable output, a cut-off reply or an API error fails rather than grading', function (Closure $response) use ($verse) {
    Http::fake(['api.cohere.com/*' => $response]);

    cohereJudge()->judge([$verse, $verse], 'for god');
})->with([
    'an item missing' => fn () => fn () => Http::response(cohereReply(['items' => [['index' => 1, 'said' => '', 'score' => 0, 'summary' => '', 'notes' => []]]])),
    'not JSON' => fn () => fn () => Http::response(['finish_reason' => 'COMPLETE', 'message' => ['content' => [['type' => 'text', 'text' => 'Sorry']]]]),
    'cut off' => fn () => fn () => Http::response(cohereReply(['items' => []], 'MAX_TOKENS')),
    'bad key' => fn () => fn () => Http::response(['message' => 'invalid api token'], 401),
    'rate limited' => fn () => fn () => Http::response(['message' => 'Too many requests'], 429),
    'unreachable' => fn () => fn () => throw new ConnectionException('timed out'),
])->throws(JudgingFailed::class);
