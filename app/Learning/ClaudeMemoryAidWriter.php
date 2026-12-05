<?php

namespace App\Learning;

use Anthropic\Beta\Messages\BetaOutputConfig\Effort;
use Anthropic\Beta\Messages\BetaTextBlock;
use Anthropic\Client;
use Anthropic\Core\Exceptions\AnthropicException;

/**
 * Writes memory aids with Claude. The instructions are in
 * resources/prompts/memory-aid.md.
 *
 * @phpstan-import-type Aid from MemoryAidWriter
 */
class ClaudeMemoryAidWriter implements MemoryAidWriter
{
    private const MAX_TOKENS = 8000;

    public const SCHEMA = [
        'type' => 'object',
        'properties' => [
            'items' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'index' => ['type' => 'integer'],
                        'shape' => ['type' => 'string'],
                        'picture' => ['type' => 'string'],
                        'watch' => [
                            'type' => 'array',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'words' => ['type' => 'string'],
                                    'tip' => ['type' => 'string'],
                                ],
                                'required' => ['words', 'tip'],
                                'additionalProperties' => false,
                            ],
                        ],
                    ],
                    'required' => ['index', 'shape', 'picture', 'watch'],
                    'additionalProperties' => false,
                ],
            ],
        ],
        'required' => ['items'],
        'additionalProperties' => false,
    ];

    public function __construct(
        private Client $client,
        private string $model,
        private string $effort,
        private float $timeout,
    ) {}

    public function write(array $items): array
    {
        try {
            $message = $this->client->beta->messages->create(
                maxTokens: self::MAX_TOKENS,
                messages: [['role' => 'user', 'content' => self::input($items)]],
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
            throw new MemoryAidFailed('Claude couldn’t write a memory aid: '.$e->getMessage(), previous: $e);
        }

        if ($message->stopReason !== 'end_turn') {
            throw new MemoryAidFailed("Claude stopped before finishing ({$message->stopReason}).");
        }

        $text = '';

        foreach ($message->content as $block) {
            if ($block instanceof BetaTextBlock) {
                $text .= $block->text;
            }
        }

        return self::parse($text, count($items));
    }

    public static function instructions(): string
    {
        return (string) file_get_contents(resource_path('prompts/memory-aid.md'));
    }

    /**
     * @param  non-empty-list<array{label: string, text: string}>  $items
     */
    public static function input(array $items): string
    {
        $lines = ['<items>'];

        foreach ($items as $index => $item) {
            $lines[] = sprintf('<item index="%d" label="%s">%s</item>', $index + 1, self::escape($item['label']), self::escape($item['text']));
        }

        $lines[] = '</items>';

        return implode("\n", $lines);
    }

    /**
     * @return non-empty-list<Aid>
     *
     * @throws MemoryAidFailed
     */
    public static function parse(string $json, int $count): array
    {
        $data = json_decode($json, true);

        if (! is_array($data) || ! is_array($data['items'] ?? null)) {
            throw new MemoryAidFailed('Claude’s memory aid couldn’t be read.');
        }

        $byIndex = [];

        foreach ($data['items'] as $item) {
            if (is_array($item) && is_int($item['index'] ?? null)) {
                $byIndex[$item['index']] = $item;
            }
        }

        $aids = [];

        for ($index = 1; $index <= $count; $index++) {
            $item = $byIndex[$index] ?? throw new MemoryAidFailed("Claude left out item {$index}.");

            $watch = [];

            foreach (is_array($item['watch'] ?? null) ? $item['watch'] : [] as $entry) {
                if (is_array($entry) && is_string($entry['words'] ?? null) && is_string($entry['tip'] ?? null)) {
                    $watch[] = ['words' => $entry['words'], 'tip' => $entry['tip']];
                }
            }

            $aids[] = [
                'shape' => is_string($item['shape'] ?? null) ? $item['shape'] : '',
                'picture' => is_string($item['picture'] ?? null) ? $item['picture'] : '',
                'watch' => $watch,
            ];
        }

        /** @var non-empty-list<Aid> */
        return $aids;
    }

    private static function escape(string $text): string
    {
        return str_replace(['&', '<', '>', '"'], ['&amp;', '&lt;', '&gt;', '&quot;'], $text);
    }
}
