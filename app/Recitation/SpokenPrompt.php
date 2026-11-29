<?php

namespace App\Recitation;

use App\Enums\Strictness;
use App\Grading\Normalizer;

/**
 * Reading the question aloud before answering it is natural, and tests
 * nothing, so it's ignored like a spoken reference (§6.2). It's still shown as
 * something the user said.
 *
 * The transcriber may mishear a word of it ("has" for "hath"), so it needn't
 * match exactly. It must be closer to the question than to the answer, so the
 * start of an answer is never taken for the question.
 */
final class SpokenPrompt
{
    /** The share of the question's words that can differ. */
    private const MOST_DIFFERENT = 0.25;

    /** How many words longer or shorter than the question it can be. */
    private const LENGTH_SLACK = 2;

    public function __construct(private Normalizer $normalizer) {}

    /**
     * What was said of the question, and what was said after it.
     *
     * @param  bool  $inProgress  Whether the user is still speaking, so may be partway through the question.
     * @return array{string, string}
     */
    public function split(string $transcript, ?string $prompt, string $target, bool $inProgress = false): array
    {
        $question = $this->keys($prompt ?? '');
        $spoken = $this->normalizer->tokens($transcript, Strictness::Verbatim);
        $said = array_column($spoken, 'key');

        if ($question === [] || $said === []) {
            return ['', $transcript];
        }

        $answer = $this->keys($target);
        $length = count($question);
        $best = null;
        $fewest = INF;

        foreach (range(max(1, $length - self::LENGTH_SLACK), $length + self::LENGTH_SLACK) as $end) {
            if ($end > count($said)) {
                break;
            }

            $different = $this->distance(array_slice($said, 0, $end), $question);

            if ($different < $fewest && $this->isQuestion(array_slice($said, 0, $end), $question, $answer)) {
                [$best, $fewest] = [$end, $different];
            }
        }

        if ($best !== null) {
            $words = array_column($spoken, 'display');

            return [implode(' ', array_slice($words, 0, $best)), implode(' ', array_slice($words, $best))];
        }

        return $inProgress && count($said) < $length && $this->isQuestion($said, array_slice($question, 0, count($said)), $answer)
            ? [$transcript, '']
            : ['', $transcript];
    }

    /**
     * @param  list<string>  $said
     * @param  list<string>  $question
     * @param  list<string>  $answer
     */
    private function isQuestion(array $said, array $question, array $answer): bool
    {
        $different = $this->distance($said, $question);

        return $different <= count($question) * self::MOST_DIFFERENT
            && $different < $this->distance($said, array_slice($answer, 0, count($said)));
    }

    /**
     * @return list<string>
     */
    private function keys(string $text): array
    {
        return array_column($this->normalizer->tokens($text, Strictness::Verbatim), 'key');
    }

    /**
     * How many words must be added, removed, or changed to get from one to the other.
     *
     * @param  list<string>  $from
     * @param  list<string>  $to
     */
    private function distance(array $from, array $to): int
    {
        $row = range(0, count($to));

        foreach ($from as $i => $word) {
            $diagonal = $row[0];
            $row[0] = $i + 1;

            foreach ($to as $j => $other) {
                $above = $row[$j + 1];
                $row[$j + 1] = min($above + 1, $row[$j] + 1, $diagonal + ($word === $other ? 0 : 1));
                $diagonal = $above;
            }
        }

        return $row[count($to)];
    }
}
