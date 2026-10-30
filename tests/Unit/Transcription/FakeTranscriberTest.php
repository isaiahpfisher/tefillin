<?php

use App\Services\Transcription\FakeTranscriber;
use App\Services\Transcription\Transcript;
use App\Services\Transcription\TranscriptionFailed;
use Symfony\Component\HttpFoundation\File\File;

function fakeAudio(): File
{
    return new File(__FILE__);
}

test('it returns the default transcript when nothing is queued', function () {
    $transcript = (new FakeTranscriber('hello world', 3.0))->transcribe(fakeAudio());

    expect($transcript->text)->toBe('hello world')
        ->and($transcript->durationSeconds)->toBe(3.0);
});

test('it returns queued transcripts in order before falling back', function () {
    $fake = (new FakeTranscriber('default'))
        ->push('first', 1.5)
        ->push(new Transcript('second', 2.0));

    expect($fake->transcribe(fakeAudio())->text)->toBe('first')
        ->and($fake->transcribe(fakeAudio())->text)->toBe('second')
        ->and($fake->transcribe(fakeAudio())->text)->toBe('default');
});

test('it throws queued failures', function () {
    $fake = (new FakeTranscriber)->pushFailure('provider down');

    expect(fn () => $fake->transcribe(fakeAudio()))
        ->toThrow(TranscriptionFailed::class, 'provider down');
});

test('it records each call with its vocabulary', function () {
    $fake = new FakeTranscriber;

    $fake->transcribe(fakeAudio(), ['Melchizedek', 'begat']);

    expect($fake->calls())->toBe([
        ['file' => __FILE__, 'vocabulary' => ['Melchizedek', 'begat']],
    ]);
});
