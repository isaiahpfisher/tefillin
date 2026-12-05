<?php

use App\Models\User;
use App\Recitation\UsageQuota;
use App\Services\Transcription\FakeTranscriber;
use App\Services\Transcription\Transcriber;
use App\Services\Transcription\TranscriptionFailed;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    $this->app->instance(Transcriber::class, new FakeTranscriber);
});

test('learning gets a stream URL from the transcriber, without a recitation', function () {
    $transcriber = Mockery::mock(Transcriber::class);
    $transcriber->shouldReceive('streamUrl')->once()->andReturn('wss://stream.test/ws?token=single-use');
    $this->app->instance(Transcriber::class, $transcriber);

    $this->postJson(route('learn.stream'))->assertOk()->assertExactJson(['url' => 'wss://stream.test/ws?token=single-use']);
});

test('with the fake transcriber there is no stream, so the browser uses typed text', function () {
    $this->postJson(route('learn.stream'))->assertOk()->assertExactJson(['url' => null]);
});

test('a stream that can’t be opened says to move on by hand', function () {
    $transcriber = Mockery::mock(Transcriber::class);
    $transcriber->shouldReceive('streamUrl')->andThrow(new TranscriptionFailed('No realtime.'));
    $this->app->instance(Transcriber::class, $transcriber);

    $this->postJson(route('learn.stream'))
        ->assertServiceUnavailable()
        ->assertJsonPath('error', 'live_unavailable');
});

test('no stream once the day’s allowance is used', function () {
    config(['tefillin.daily_transcription_minutes' => 1]);
    app(UsageQuota::class)->record($this->user, 60.0);

    $this->postJson(route('learn.stream'))
        ->assertForbidden()
        ->assertJsonPath('error', 'quota_exhausted');
});
