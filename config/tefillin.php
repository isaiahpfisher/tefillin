<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Vite Hot File
    |--------------------------------------------------------------------------
    |
    | Where to look for a running Vite dev server. The browser tests change it
    | so they always use the built assets (playwright.config.ts).
    |
    */

    'hot_file' => env('TEFILLIN_HOT_FILE'),

    /*
    |--------------------------------------------------------------------------
    | Daily Transcription Allowance
    |--------------------------------------------------------------------------
    |
    | Minutes of recorded audio each user may have transcribed per practice
    | day (§5.9). Live interim requests don't count.
    |
    */

    'daily_transcription_minutes' => (int) env('TEFILLIN_DAILY_TRANSCRIPTION_MINUTES', 60),

    /*
    |--------------------------------------------------------------------------
    | Grading Defaults
    |--------------------------------------------------------------------------
    |
    | The strictness new users start with (§5.3): "standard", "verbatim" or
    | "meaning". Users and collections can change it in their settings.
    |
    */

    'default_strictness' => env('TEFILLIN_DEFAULT_STRICTNESS', 'standard'),

    /*
    |--------------------------------------------------------------------------
    | Meaning Mode
    |--------------------------------------------------------------------------
    |
    | A recitation that fails the word check passes in Meaning mode if every
    | clause keeps its meaning (§5.3). A clause that's almost word-perfect
    | passes without being scored. The others must pass the guard checks
    | (negation, names, word overlap) and score at least the threshold from
    | the meaning service, 0–1. With its default entailment check, scores land
    | near 0 or 1, so the threshold matters little. With the embedding method,
    | translations far from modern English (KJV) may need a lower one.
    | Tune them with `php artisan meaning:calibrate`.
    |
    */

    'meaning' => [
        'threshold' => (float) env('MEANING_THRESHOLD', 0.85),

        // By translation code. Unset ones use the threshold above.
        'thresholds' => array_filter([
            'KJV' => env('MEANING_THRESHOLD_KJV'),
            'ESV' => env('MEANING_THRESHOLD_ESV'),
        ], fn ($value) => $value !== null && $value !== ''),

        // How much of the meaning (%) must be said for each grade (§5.3), from
        // Grade::GOOD_FROM for Good. Below min_kept, too much was left out to
        // pass. Easy also needs every reworded part to be complete.
        'easy_from' => (int) env('MEANING_EASY_FROM', 98),
        'min_kept' => (int) env('MEANING_MIN_KEPT', 75),

        // A clause with at least this word accuracy (%) needs no meaning check.
        'clause_ok_accuracy' => (int) env('MEANING_CLAUSE_OK_ACCURACY', 90),

        // A unit must contain at least this share (%) of its target's meaningful words.
        'min_word_overlap' => (int) env('MEANING_MIN_WORD_OVERLAP', 50),
    ],

];
