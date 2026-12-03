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

];
