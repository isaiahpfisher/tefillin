<?php

namespace App\Finding;

use Anthropic\Beta\Messages\BetaOutputConfig\Effort;
use Anthropic\Beta\Messages\BetaTextBlock;
use Anthropic\Client;
use Anthropic\Core\Exceptions\AnthropicException;

/**
 * Finds passages with Claude. Only the user's description is sent. The
 * instructions are in resources/prompts/find-verses.md.
 *
 * @phpstan-import-type Found from VerseFinder
 */
class ClaudeVerseFinder implements VerseFinder
{
    private const MAX_TOKENS = 2000;

    public const SCHEMA = [
        'type' => 'object',
        'properties' => [
            'passages' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'reference' => ['type' => 'string'],
                        'why' => ['type' => 'string'],
                    ],
                    'required' => ['reference', 'why'],
                    'additionalProperties' => false,
                ],
            ],
            'message' => ['type' => 'string'],
        ],
        'required' => ['passages', 'message'],
        'additionalProperties' => false,
    ];

    public function __construct(
        private Client $client,
        private string $model,
        private string $effort,
        private float $timeout,
    ) {}

    public function find(string $request): array
    {
        try {
            $message = $this->client->beta->messages->create(
                maxTokens: self::MAX_TOKENS,
                messages: [['role' => 'user', 'content' => self::input($request)]],
                model: $this->model,
                fallbacks: 'default',
                outputConfig: [
                    'effort' => Effort::from($this->effort),
                    'format' => ['type' => 'json_schema', 'schema' => self::SCHEMA],
                ],
                system: [['type' => 'text', 'text' => self::instructions(), 'cacheControl' => ['type' => 'ephemeral']]],
                betas: ['server-side-fallback-2026-07-01'],
                requestOptions: ['timeout' => $this->timeout],
            );
        } catch (AnthropicException $e) {
            throw new FindingFailed('Claude couldn’t find passages: '.$e->getMessage(), previous: $e);
        }

        if ($message->stopReason !== 'end_turn') {
            throw new FindingFailed("Claude stopped before finishing ({$message->stopReason}).");
        }

        $text = '';

        foreach ($message->content as $block) {
            if ($block instanceof BetaTextBlock) {
                $text .= $block->text;
            }
        }

        return self::parse($text);
    }

    public static function instructions(): string
    {
        return (string) file_get_contents(resource_path('prompts/find-verses.md'));
    }

    public static function input(string $request): string
    {
        return '<request>'.str_replace(['&', '<', '>'], ['&amp;', '&lt;', '&gt;'], $request).'</request>';
    }

    /**
     * @return Found
     *
     * @throws FindingFailed
     */
    public static function parse(string $json): array
    {
        $data = json_decode($json, true);

        if (! is_array($data) || ! is_array($data['passages'] ?? null)) {
            throw new FindingFailed('Claude’s suggestions couldn’t be read.');
        }

        $passages = [];

        foreach ($data['passages'] as $passage) {
            if (is_array($passage) && is_string($passage['reference'] ?? null) && trim($passage['reference']) !== '') {
                $passages[] = [
                    'reference' => trim($passage['reference']),
                    'why' => is_string($passage['why'] ?? null) ? trim($passage['why']) : '',
                ];
            }
        }

        return [
            'passages' => $passages,
            'message' => is_string($data['message'] ?? null) ? trim($data['message']) : '',
        ];
    }
}
