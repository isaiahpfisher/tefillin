<?php

namespace App\Grading\Judge;

use Anthropic\Beta\Messages\BetaOutputConfig\Effort;
use Anthropic\Beta\Messages\BetaTextBlock;
use Anthropic\Client;
use Anthropic\Core\Exceptions\AnthropicException;

/**
 * Grades with Claude. Only the text and the transcript are sent, never audio.
 * The instructions and worked examples are in resources/prompts/judge.md.
 */
class ClaudeJudge implements RecitationJudge
{
    private const MAX_TOKENS = 32000;

    public const SCHEMA = [
        'type' => 'object',
        'properties' => [
            'items' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'index' => ['type' => 'integer'],
                        'said' => ['type' => 'string'],
                        'score' => ['type' => 'integer'],
                        'summary' => ['type' => 'string'],
                        'heresy' => ['type' => 'string'],
                        'notes' => [
                            'type' => 'array',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'kind' => ['type' => 'string', 'enum' => ['changed', 'missed', 'added', 'moved']],
                                    'reference' => ['type' => 'string'],
                                    'context' => ['type' => 'string'],
                                    'said' => ['type' => 'string'],
                                    'counts' => ['type' => 'boolean'],
                                    'note' => ['type' => 'string'],
                                ],
                                'required' => ['kind', 'reference', 'context', 'said', 'counts', 'note'],
                                'additionalProperties' => false,
                            ],
                        ],
                    ],
                    'required' => ['index', 'said', 'score', 'summary', 'heresy', 'notes'],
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

    public function judge(array $items, string|array $said): array
    {
        try {
            $message = $this->client->beta->messages->create(
                maxTokens: self::MAX_TOKENS,
                messages: [['role' => 'user', 'content' => self::input($items, $said)]],
                model: $this->model,
                // A refusal is retried on another model rather than failing the recitation.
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
            throw new JudgingFailed('Claude couldn’t grade the recitation: '.$e->getMessage(), previous: $e);
        }

        if ($message->stopReason !== 'end_turn') {
            throw new JudgingFailed("Claude stopped before finishing ({$message->stopReason}).");
        }

        $text = '';

        foreach ($message->content as $block) {
            if ($block instanceof BetaTextBlock) {
                $text .= $block->text;
            }
        }

        return self::parse($text, count($items));
    }

    /**
     * The grading instructions, which never change between requests so they
     * can be cached.
     */
    public static function instructions(): string
    {
        return (string) file_get_contents(resource_path('prompts/judge.md'));
    }

    /**
     * @param  non-empty-list<array{label: string, text: string}>  $items
     * @param  string|non-empty-list<string>  $said
     */
    public static function input(array $items, string|array $said): string
    {
        $lines = ['<items>'];

        foreach ($items as $index => $item) {
            $lines[] = sprintf('<item index="%d" label="%s">%s</item>', $index + 1, self::escape($item['label']), self::escape($item['text']));
        }

        $lines[] = '</items>';

        if (is_string($said)) {
            $lines[] = '<recitation>'.self::escape($said).'</recitation>';
        } else {
            foreach ($said as $index => $answer) {
                $lines[] = sprintf('<answer index="%d">%s</answer>', $index + 1, self::escape($answer));
            }
        }

        return implode("\n", $lines);
    }

    /**
     * @return non-empty-list<Verdict>
     *
     * @throws JudgingFailed
     */
    public static function parse(string $json, int $count): array
    {
        $data = json_decode($json, true);
        $items = is_array($data) && is_array($data['items'] ?? null) ? $data['items'] : null;

        if ($items === null) {
            throw new JudgingFailed('Claude’s grade couldn’t be read.');
        }

        $byIndex = [];

        foreach ($items as $item) {
            if (is_array($item) && isset($item['index'])) {
                $byIndex[(int) $item['index']] = Verdict::fromArray($item);
            }
        }

        $verdicts = [];

        for ($index = 1; $index <= $count; $index++) {
            $verdicts[] = $byIndex[$index] ?? throw new JudgingFailed("Claude didn’t grade item {$index}.");
        }

        if ($verdicts === []) {
            throw new JudgingFailed('There was nothing to grade.');
        }

        return $verdicts;
    }

    /**
     * Only what would break the tags, so apostrophes reach Claude as they are
     * and come back unchanged in its notes.
     */
    private static function escape(string $text): string
    {
        return str_replace(['&', '<', '>', '"'], ['&amp;', '&lt;', '&gt;', '&quot;'], $text);
    }
}
