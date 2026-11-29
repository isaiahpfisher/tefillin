<?php

namespace App\Grading;

use App\Bible\Book;
use App\Enums\Forgiveness;
use App\Enums\Strictness;
use App\Enums\WordStatus;

/**
 * Decides which differences in an alignment count as errors (§5.3, §5.4, §6.2).
 *
 * Inserted words are judged by the run they belong to:
 *
 * - A spoken reference at the very start or end is ignored.
 * - A run ending in words the user already said is a restart. Those words are
 *   forgiven, as is anything else in the run that appears just ahead in the
 *   target. Other words in it are abandoned mistakes, i.e. self-corrections.
 * - A single word right before a correct word is treated as a self-correction
 *   ("have eternal… everlasting life"). Text alone can't separate this from
 *   one genuinely extra word, so this leans toward the user, whose grade can't
 *   be appealed. Longer runs ("so very much loved") are insertions.
 */
final class RecitationRules
{
    private const REFERENCE_WORDS = 'chapter verse verses through to first second third';

    public function __construct(private Normalizer $normalizer) {}

    /**
     * @param  list<AlignedWord>  $alignment
     * @param  list<Token>  $target
     * @param  list<Token>  $spoken
     * @param  Book|null  $book  The book whose reference the user might say aloud.
     * @return list<WordDiff>
     */
    public function apply(array $alignment, array $target, array $spoken, Strictness $strictness, ?Book $book = null): array
    {
        $lenient = $strictness->isLenient();
        $diffs = [];
        $position = 0;
        $count = count($alignment);

        foreach ($alignment as $word) {
            if ($word->target !== null) {
                $position = $word->target;

                break;
            }
        }

        for ($i = 0; $i < $count; $i++) {
            $word = $alignment[$i];

            if ($word->target !== null) {
                $replacement = $word->spoken === null ? $this->loneInsertionAt($alignment, $i + 1) : null;
                $diffs[] = $this->targetDiff($word->target, $word->spoken ?? $replacement, $target, $spoken, $lenient);
                $position = $word->target + 1;
                $i += $replacement === null ? 0 : 1;

                continue;
            }

            $end = $i;

            while ($end < $count && $alignment[$end]->target === null) {
                $end++;
            }

            /** @var list<int> $run */
            $run = array_column(array_slice($alignment, $i, $end - $i), 'spoken');
            $atEdge = $i === 0 || $end === $count;
            $next = $alignment[$end] ?? null;
            $correctsNext = $next?->spoken !== null && $next->target !== null
                && $target[$next->target]->key === $spoken[$next->spoken]->key;

            array_push($diffs, ...$this->runDiffs($run, $position, $atEdge, $correctsNext, $target, $spoken, $lenient, $book));
            $i = $end - 1;
        }

        return $diffs;
    }

    /**
     * One word said right after a dropped word was said in its place, which
     * is a single substitution rather than a miss and an insertion.
     *
     * @param  list<AlignedWord>  $alignment
     */
    private function loneInsertionAt(array $alignment, int $index): ?int
    {
        $word = $alignment[$index] ?? null;
        $after = $alignment[$index + 1] ?? null;

        return $word?->target === null && ($after === null || $after->target !== null) ? $word?->spoken : null;
    }

    /**
     * @param  list<Token>  $target
     * @param  list<Token>  $spoken
     */
    private function targetDiff(int $index, ?int $spokenIndex, array $target, array $spoken, bool $lenient): WordDiff
    {
        $token = $target[$index];
        $said = $spokenIndex === null ? null : $spoken[$spokenIndex];

        if ($said === null) {
            $free = $lenient && Aligner::isFunctionWord($token);

            return new WordDiff(WordStatus::Missing, $index, $token->display, null, ! $free, $free ? Forgiveness::FunctionWord : null);
        }

        if ($said->key === $token->key) {
            return new WordDiff(WordStatus::Correct, $index, $token->display, $said->display, false);
        }

        $free = $lenient && Aligner::isFunctionWord($token) && Aligner::isFunctionWord($said);

        return new WordDiff(WordStatus::Substituted, $index, $token->display, $said->display, ! $free, $free ? Forgiveness::FunctionWord : null);
    }

    /**
     * @param  list<int>  $run  Spoken indexes.
     * @param  list<Token>  $target
     * @param  list<Token>  $spoken
     * @return list<WordDiff>
     */
    private function runDiffs(array $run, int $position, bool $atEdge, bool $correctsNext, array $target, array $spoken, bool $lenient, ?Book $book): array
    {
        $tokens = array_map(fn (int $i) => $spoken[$i], $run);

        if ($atEdge && $book !== null && $this->isReference($tokens, $book)) {
            return array_map(fn (Token $t) => $this->inserted($t, false, Forgiveness::Reference), $tokens);
        }

        $keys = array_column($tokens, 'key');
        $repeated = $this->repeatedSuffixLength($keys, $target, $position);

        // The rare case where the first attempt was aligned as the extra one.
        if ($repeated === 0 && $keys === array_column(array_slice($target, $position, count($keys)), 'key')) {
            $repeated = count($keys);
        }

        $abandoned = count($tokens) - $repeated;

        if ($repeated > 0) {
            $ahead = array_column(array_slice($target, $position, $abandoned + 2), 'key');

            return array_map(function (Token $token, int $i) use ($abandoned, $ahead, $lenient) {
                return $i >= $abandoned || in_array($token->key, $ahead, true)
                    ? $this->inserted($token, false, Forgiveness::Restart)
                    : $this->selfCorrection($token, $lenient);
            }, $tokens, array_keys($tokens));
        }

        // The silent "not" in a spoken "can't" was never a word on its own.
        if (count($tokens) === 1 && $tokens[0]->display !== '' && $correctsNext && ! ($lenient && Aligner::isFunctionWord($tokens[0]))) {
            return [$this->selfCorrection($tokens[0], $lenient)];
        }

        return array_map(function (Token $token) use ($lenient) {
            $free = $lenient && Aligner::isFunctionWord($token);

            return $this->inserted($token, ! $free, $free ? Forgiveness::FunctionWord : null);
        }, $tokens);
    }

    /**
     * The longest tail of the run that repeats the target words just before
     * this position.
     *
     * @param  list<string>  $keys
     * @param  list<Token>  $target
     */
    private function repeatedSuffixLength(array $keys, array $target, int $position): int
    {
        for ($length = min(count($keys), $position); $length > 0; $length--) {
            $before = array_column(array_slice($target, $position - $length, $length), 'key');

            if (array_slice($keys, -$length) === $before) {
                return $length;
            }
        }

        return 0;
    }

    /**
     * @param  list<Token>  $tokens
     */
    private function isReference(array $tokens, Book $book): bool
    {
        $bookKeys = [];

        foreach ([$book->label(), $book->chapterLabel()] as $name) {
            foreach ($this->normalizer->tokens($name, Strictness::Verbatim) as $token) {
                if (! $token->isNumber) {
                    $bookKeys[] = $token->key;
                }
            }
        }

        $extra = array_column($this->normalizer->tokens(self::REFERENCE_WORDS, Strictness::Verbatim), 'key');
        $namesBook = false;

        foreach ($tokens as $token) {
            $isBook = in_array($token->key, $bookKeys, true);
            $namesBook = $namesBook || $isBook;

            if (! $isBook && ! $token->isNumber && ! in_array($token->key, $extra, true)) {
                return false;
            }
        }

        return $namesBook;
    }

    private function selfCorrection(Token $token, bool $lenient): WordDiff
    {
        return $this->inserted($token, ! $lenient, Forgiveness::SelfCorrection);
    }

    private function inserted(Token $token, bool $counts, ?Forgiveness $forgiveness): WordDiff
    {
        return new WordDiff(WordStatus::Inserted, null, null, $token->display, $counts, $forgiveness);
    }
}
