<?php

return [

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
