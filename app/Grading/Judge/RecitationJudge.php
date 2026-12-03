<?php

namespace App\Grading\Judge;

/**
 * Compares what was said with the text being memorized and scores each item
 * (§5.1) on its meaning, for Meaning mode (§5.10). Word for word is graded
 * without it, by WordForWord.
 */
interface RecitationJudge
{
    /**
     * @param  non-empty-list<array{label: string, text: string}>  $items  In order.
     * @param  string|non-empty-list<string>  $said  One transcript for all the items, or one per item.
     * @return non-empty-list<Verdict> One per item, in the same order.
     *
     * @throws JudgingFailed
     */
    public function judge(array $items, string|array $said): array;
}
