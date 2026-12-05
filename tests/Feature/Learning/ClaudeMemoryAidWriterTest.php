<?php

use Anthropic\Client;
use App\Learning\ClaudeMemoryAidWriter;
use App\Learning\MemoryAidFailed;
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
function aidWriter(array $responses, array &$history = []): ClaudeMemoryAidWriter
{
    $stack = HandlerStack::create(new MockHandler($responses));
    $stack->push(Middleware::history($history));

    $client = new Client(apiKey: 'test-key', requestOptions: ['transporter' => new Guzzle(['handler' => $stack]), 'maxRetries' => 0]);

    return new ClaudeMemoryAidWriter($client, 'claude-opus-5-5', 'low', 30);
}

function aidReply(string $text, string $stopReason = 'end_turn'): Response
{
    return new Response(200, ['Content-Type' => 'application/json'], json_encode([
        'id' => 'msg_1',
        'type' => 'message',
        'role' => 'assistant',
        'model' => 'claude-opus-5-5',
        'content' => [['type' => 'text', 'text' => $text]],
        'stop_reason' => $stopReason,
        'stop_sequence' => null,
        'usage' => ['input_tokens' => 10, 'output_tokens' => 10],
    ]));
}

$psalm = ['label' => 'Psalm 119:11 (KJV)', 'text' => 'Thy word have I hid in mine heart, that I might not sin against thee.'];
$aid = ['shape' => 'Two halves.', 'picture' => 'A folded page.', 'watch' => [['words' => 'not sin', 'tip' => 'Keep “not”.']]];

test('it sends the text with cached instructions and a schema', function () use ($psalm, $aid) {
    $history = [];
    aidWriter([aidReply(json_encode(['items' => [['index' => 1, ...$aid]]]))], $history)->write([$psalm]);

    $request = $history[0]['request'];
    $body = json_decode((string) $request->getBody(), true);

    expect($request->getHeaderLine('anthropic-beta'))->toContain('server-side-fallback-2026-07-01')
        ->and($body['model'])->toBe('claude-opus-5-5')
        ->and($body['fallbacks'])->toBe('default')
        ->and($body['output_config']['effort'])->toBe('low')
        ->and($body['output_config']['format']['type'])->toBe('json_schema')
        ->and($body['system'][0]['text'])->toContain('## Worked example')
        ->and($body['system'][0]['cache_control'])->toBe(['type' => 'ephemeral'])
        ->and($body['messages'][0]['content'])->toBe(implode("\n", [
            '<items>',
            '<item index="1" label="Psalm 119:11 (KJV)">Thy word have I hid in mine heart, that I might not sin against thee.</item>',
            '</items>',
        ]));
});

test('it reads an aid for each item, in order', function () use ($psalm, $aid) {
    $aids = aidWriter([aidReply(json_encode(['items' => [
        ['index' => 2, 'shape' => 'Second.', 'picture' => '', 'watch' => []],
        ['index' => 1, ...$aid],
    ]]))])->write([$psalm, $psalm]);

    expect($aids)->toBe([$aid, ['shape' => 'Second.', 'picture' => '', 'watch' => []]]);
});

test('a missing item, unreadable output, a cut-off reply or an API error fails', function (Response $response) use ($psalm) {
    aidWriter([$response])->write([$psalm, $psalm]);
})->with([
    'an item missing' => fn () => aidReply(json_encode(['items' => [['index' => 1, 'shape' => '', 'picture' => '', 'watch' => []]]])),
    'not JSON' => fn () => aidReply('Sorry'),
    'cut off' => fn () => aidReply('{"items": [', 'max_tokens'),
    'overloaded' => fn () => new Response(529, ['Content-Type' => 'application/json'], json_encode([
        'type' => 'error', 'error' => ['type' => 'overloaded_error', 'message' => 'Overloaded'],
    ])),
])->throws(MemoryAidFailed::class);
