<?php

namespace App\Grading\Judge;

use Closure;

/**
 * For tests and for development without a Claude key. Tests queue verdicts;
 * otherwise it scores the share of the text's words said in order, which is
 * strict but predictable. It refuses to run in production.
 */
class FakeJudge implements RecitationJudge
{
    /** @var list<list<Verdict>|JudgingFailed|Closure(list<array{label: string, text: string}>, string|list<string>): list<Verdict>> */
    private array $queue = [];

    /** @var list<array{items: list<array{label: string, text: string}>, said: string|list<string>}> */
    public array $calls = [];

    /**
     * @param  list<Verdict>|JudgingFailed|Closure(list<array{label: string, text: string}>, string|list<string>): list<Verdict>  $result
     */
    public function push(array|JudgingFailed|Closure $result): static
    {
        $this->queue[] = $result;

        return $this;
    }

    public function judge(array $items, string|array $said): array
    {
        $this->calls[] = ['items' => $items, 'said' => $said];
        $next = array_shift($this->queue);

        if ($next instanceof JudgingFailed) {
            throw $next;
        }

        if ($next instanceof Closure) {
            $next = $next($items, $said);
        }

        /** @var non-empty-list<Verdict> */
        return $next ?? $this->score($items, $said);
    }

    /**
     * @param  non-empty-list<array{label: string, text: string}>  $items
     * @param  string|non-empty-list<string>  $said
     * @return non-empty-list<Verdict>
     */
    private function score(array $items, string|array $said): array
    {
        $remaining = is_string($said) ? self::words($said) : [];
        $verdicts = [];

        foreach ($items as $index => $item) {
            $target = self::words($item['text']);
            $spoken = is_string($said) ? $remaining : self::words($said[$index] ?? '');
            [$matched, $last] = self::matches($target, $spoken);

            // With one transcript for everything, this item gets the words up to its last match.
            $mine = is_string($said) ? array_slice($spoken, 0, $last + 1) : $spoken;

            if (is_string($said)) {
                $remaining = array_slice($spoken, $last + 1);
            }

            $missed = array_values(array_diff_key($target, $matched));
            $score = $target === [] ? 100 : (int) floor(count($matched) / count($target) * 100);

            $verdicts[] = new Verdict(
                $score,
                implode(' ', $mine),
                $score === 100 ? 'Word for word.' : 'Some words were missed.',
                $missed === [] ? [] : [new Note(NoteKind::Missed, implode(' ', $missed), implode(' ', $missed), '', true, 'Not said')],
            );
        }

        return $verdicts;
    }

    /**
     * The longest run of the text's words said in order.
     *
     * @param  list<string>  $target
     * @param  list<string>  $spoken
     * @return array{array<int, string>, int} The matched target words by index, and the last spoken index used.
     */
    private static function matches(array $target, array $spoken): array
    {
        $rows = count($target);
        $columns = count($spoken);
        $lengths = array_fill(0, $rows + 1, array_fill(0, $columns + 1, 0));

        for ($i = $rows - 1; $i >= 0; $i--) {
            for ($j = $columns - 1; $j >= 0; $j--) {
                $lengths[$i][$j] = $target[$i] === $spoken[$j]
                    ? $lengths[$i + 1][$j + 1] + 1
                    : max($lengths[$i + 1][$j], $lengths[$i][$j + 1]);
            }
        }

        $matched = [];
        $last = -1;
        $i = 0;
        $j = 0;

        while ($i < $rows && $j < $columns) {
            if ($target[$i] === $spoken[$j]) {
                $matched[$i] = $target[$i];
                $last = $j;
                $i++;
                $j++;
            } elseif ($lengths[$i + 1][$j] >= $lengths[$i][$j + 1]) {
                $i++;
            } else {
                $j++;
            }
        }

        return [$matched, $last];
    }

    /**
     * @return list<string>
     */
    private static function words(string $text): array
    {
        $text = mb_strtolower(str_replace(['’', "'"], '', $text));

        return array_values(array_filter(preg_split('/[^\p{L}\p{N}]+/u', $text) ?: [], fn (string $word) => $word !== ''));
    }
}
