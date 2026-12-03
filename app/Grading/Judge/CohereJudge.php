<?php

namespace App\Grading\Judge;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Grades with Cohere's Chat API (https://docs.cohere.com/reference/chat), as a
 * stand-in until a Claude key is available. It sends the same instructions,
 * input and schema as ClaudeJudge, so only the API differs. The instructions
 * were written for Claude, so expect rougher grades and run `judge:eval`.
 */
class CohereJudge implements RecitationJudge
{
    private const MAX_TOKENS = 32000;

    public function __construct(
        private string $apiKey,
        private string $model,
        private float $timeout,
        private string $baseUrl = 'https://api.cohere.com',
    ) {}

    public function judge(array $items, string|array $said): array
    {
        try {
            $response = Http::withToken($this->apiKey)
                ->acceptJson()
                ->timeout($this->timeout)
                ->post(rtrim($this->baseUrl, '/').'/v2/chat', [
                    'model' => $this->model,
                    'stream' => false,
                    'max_tokens' => self::MAX_TOKENS,
                    'temperature' => 0,
                    'messages' => [
                        ['role' => 'system', 'content' => ClaudeJudge::instructions()],
                        ['role' => 'user', 'content' => ClaudeJudge::input($items, $said)],
                    ],
                    'response_format' => ['type' => 'json_object', 'schema' => ClaudeJudge::SCHEMA],
                ]);
        } catch (ConnectionException $e) {
            throw new JudgingFailed('Couldn’t reach Cohere: '.$e->getMessage(), previous: $e);
        }

        if ($response->failed()) {
            $message = $response->json('message');

            throw new JudgingFailed("Cohere couldn’t grade the recitation (HTTP {$response->status()})".(is_string($message) ? ": {$message}" : '.'));
        }

        $finish = $response->json('finish_reason');

        if (! is_string($finish) || strtoupper($finish) !== 'COMPLETE') {
            throw new JudgingFailed('Cohere stopped before finishing ('.(is_string($finish) ? $finish : 'no reason').').');
        }

        $text = '';

        foreach ((array) $response->json('message.content', []) as $block) {
            if (is_array($block) && ($block['type'] ?? null) === 'text' && is_string($block['text'] ?? null)) {
                $text .= $block['text'];
            }
        }

        return ClaudeJudge::parse($text, count($items));
    }
}
