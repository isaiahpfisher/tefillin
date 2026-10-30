<?php

namespace App\Grading;

/**
 * One word of a target text or transcript.
 *
 * A number phrase ("an hundred and forty") is a single token. In Standard
 * mode a contraction is two tokens; the second has an empty display.
 */
final readonly class Token
{
    /**
     * @param  string  $display  The word as written, with its punctuation.
     * @param  string  $word  Lowercase with no punctuation.
     * @param  string  $key  What the aligner compares: `word` after number and homophone canonicalization.
     */
    public function __construct(
        public string $display,
        public string $word,
        public string $key,
        public bool $isNumber = false,
    ) {}
}
