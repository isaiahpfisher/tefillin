<?php

use App\Grading\Meaning\FakeSimilarityScorer;
use App\Grading\Meaning\SimilarityScorer;
use Illuminate\Support\Facades\File;

beforeEach(function () {
    $this->scorer = new FakeSimilarityScorer(0.9);
    $this->app->instance(SimilarityScorer::class, $this->scorer);
});

test('labelled cases are scored and a threshold suggested', function (string $code) {
    $this->artisan('meaning:calibrate', ['--translation' => $code])
        ->expectsOutputToContain("labelled {$code} cases")
        ->expectsOutputToContain('Best threshold')
        ->assertSuccessful();

    expect($this->scorer->calls())->not->toBeEmpty();
})->with(['KJV', 'ESV']);

test('it stops when the meaning service is down', function () {
    $this->scorer->willFail();

    $this->artisan('meaning:calibrate', ['--translation' => 'KJV'])
        ->expectsOutputToContain('meaning service is unavailable')
        ->assertFailed();
});

test('a translation without labelled cases says how to collect some', function () {
    File::delete(storage_path('app/meaning-calibration/niv.json'));

    $this->artisan('meaning:calibrate', ['--translation' => 'NIV'])
        ->expectsOutputToContain('--export')
        ->assertFailed();
});
