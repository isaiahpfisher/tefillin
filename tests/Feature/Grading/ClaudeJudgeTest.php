<?php

use Anthropic\Client;
use App\Grading\Judge\ClaudeJudge;
use App\Grading\Judge\JudgingFailed;
use App\Grading\Judge\NoteKind;
use GuzzleHttp\Client as Guzzle;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;

/**
 * @param  list<Response>  $responses
 * @param  array<int, array{request: RequestInterface}>  $history
 */
function claudeJudge(array $responses, array &$history = []): ClaudeJudge
{
    $stack = HandlerStack::create(new MockHandler($responses));
    $stack->push(Middleware::history($history));

    $client = new Client(apiKey: 'test-key', requestOptions: ['transporter' => new Guzzle(['handler' => $stack]), 'maxRetries' => 0]);

    return new ClaudeJudge($client, 'claude-opus-5-5', 'low', 30);
}

/**
 * @param  array<string, mixed>  $output
 */
function claudeReply(array $output, string $stopReason = 'end_turn'): Response
{
    return new Response(200, ['Content-Type' => 'application/json'], json_encode([
        'id' => 'msg_1',
        'type' => 'message',
        'role' => 'assistant',
        'model' => 'claude-opus-5-5',
        'content' => [['type' => 'text', 'text' => json_encode($output)]],
        'stop_reason' => $stopReason,
        'stop_sequence' => null,
        'usage' => ['input_tokens' => 10, 'output_tokens' => 10],
    ]));
}

$verse = ['label' => 'John 3:16 (KJV)', 'text' => 'For God so loved the world, that he gave his only begotten Son.'];

test('it sends the text and transcript with the grading instructions and a schema', function () use ($verse) {
    $history = [];
    $judge = claudeJudge([claudeReply(['items' => [['index' => 1, 'said' => 'for god so loved the world', 'score' => 100, 'summary' => 'Perfect.', 'notes' => []]]])], $history);

    $judge->judge([$verse], 'for god so loved the world');

    $request = $history[0]['request'];
    $body = json_decode((string) $request->getBody(), true);

    expect((string) $request->getUri())->toEndWith('/v1/messages')
        ->and($request->getHeaderLine('authorization'))->toBe('Bearer test-key')
        ->and($request->getHeaderLine('anthropic-beta'))->toContain('server-side-fallback-2026-07-01')
        ->and($body['model'])->toBe('claude-opus-5-5')
        ->and($body['fallbacks'])->toBe('default')
        ->and($body['output_config']['effort'])->toBe('low')
        ->and($body['output_config']['format']['type'])->toBe('json_schema')
        ->and($body['output_config']['format']['schema']['required'])->toBe(['items'])
        ->and($body['system'][0]['text'])->toContain('## Worked examples')
        ->and($body['system'][0]['cache_control'])->toBe(['type' => 'ephemeral'])
        ->and($body['messages'][0]['content'])->toBe(implode("\n", [
            '<items>',
            '<item index="1" label="John 3:16 (KJV)">For God so loved the world, that he gave his only begotten Son.</item>',
            '</items>',
            '<recitation>for god so loved the world</recitation>',
        ]));
});

test('separate answers are sent one per card', function () {
    expect(ClaudeJudge::input(
        [['label' => 'What is the chief end of man?', 'text' => "Man's chief end is to glorify God."], ['label' => 'Q2', 'text' => 'A & B <c>']],
        ['mans chief end', ''],
    ))->toBe(implode("\n", [
        '<items>',
        '<item index="1" label="What is the chief end of man?">Man\'s chief end is to glorify God.</item>',
        '<item index="2" label="Q2">A &amp; B &lt;c&gt;</item>',
        '</items>',
        '<answer index="1">mans chief end</answer>',
        '<answer index="2"></answer>',
    ]));
});

test('it reads a verdict for each item, in order', function () use ($verse) {
    $judge = claudeJudge([claudeReply(['items' => [
        ['index' => 2, 'said' => '', 'score' => 0, 'summary' => 'Not said.', 'notes' => []],
        ['index' => 1, 'said' => 'for god so loved the world', 'score' => 140, 'summary' => 'Close!', 'notes' => [
            ['kind' => 'missed', 'reference' => 'only begotten Son', 'context' => 'his only begotten Son', 'said' => '', 'counts' => true, 'note' => 'Not said'],
            ['kind' => 'changed', 'reference' => 'Son', 'context' => 'begotten Son', 'said' => 'sun', 'counts' => false, 'note' => 'Sounds the same'],
        ]],
    ]])]);

    $verdicts = $judge->judge([$verse, $verse], 'for god so loved the world');

    expect($verdicts)->toHaveCount(2)
        ->and($verdicts[0]->score)->toBe(100)
        ->and($verdicts[0]->notes[0]->kind)->toBe(NoteKind::Missed)
        ->and($verdicts[0]->notes[0]->context)->toBe('his only begotten Son')
        ->and($verdicts[0]->counted())->toHaveCount(1)
        ->and($verdicts[1]->score)->toBe(0);
});

test('it reads a heresy, and treats an empty one as none', function () use ($verse) {
    $judge = claudeJudge([claudeReply(['items' => [
        ['index' => 1, 'said' => 'the word was a god', 'score' => 80, 'summary' => 'Close.', 'heresy' => ' Arianism: the Word made a lesser god. ', 'notes' => []],
        ['index' => 2, 'said' => 'for god so loved the world', 'score' => 100, 'summary' => 'Perfect.', 'heresy' => '', 'notes' => []],
    ]])]);

    $verdicts = $judge->judge([$verse, $verse], 'the word was a god for god so loved the world');

    expect($verdicts[0]->heresy)->toBe('Arianism: the Word made a lesser god.')
        ->and($verdicts[1]->heresy)->toBeNull();
});

test('a missing item, unreadable output, a cut-off reply or an API error fails rather than grading', function (Response $response) use ($verse) {
    claudeJudge([$response])->judge([$verse, $verse], 'for god');
})->with([
    'an item missing' => fn () => claudeReply(['items' => [['index' => 1, 'said' => '', 'score' => 0, 'summary' => '', 'notes' => []]]]),
    'not JSON' => fn () => new Response(200, ['Content-Type' => 'application/json'], json_encode([
        'id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-5',
        'content' => [['type' => 'text', 'text' => 'Sorry']], 'stop_reason' => 'end_turn', 'stop_sequence' => null,
        'usage' => ['input_tokens' => 1, 'output_tokens' => 1],
    ])),
    'cut off' => fn () => claudeReply(['items' => []], 'max_tokens'),
    'refused' => fn () => claudeReply(['items' => []], 'refusal'),
    'out of credit' => fn () => new Response(400, ['Content-Type' => 'application/json'], json_encode([
        'type' => 'error', 'error' => ['type' => 'invalid_request_error', 'message' => 'Your credit balance is too low'],
    ])),
    'overloaded' => fn () => new Response(529, ['Content-Type' => 'application/json'], json_encode([
        'type' => 'error', 'error' => ['type' => 'overloaded_error', 'message' => 'Overloaded'],
    ])),
])->throws(JudgingFailed::class);
