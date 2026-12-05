<?php

use App\Models\Document;
use App\Models\Section;
use App\Models\Unit;
use App\Models\User;
use App\Services\Transcription\FakeTranscriber;
use App\Services\Transcription\Transcriber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

const SCHEDULE_TEXT = 'The Lord is my shepherd';

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);

    $this->app->instance(Transcriber::class, new FakeTranscriber);

    $document = Document::factory()->for($this->user)->create(['title' => 'My Catechism']);
    $this->section = Section::factory()->for($document)->create(['title' => 'Part one']);
    $this->unit = Unit::factory()->for($this->section)->for($this->user)->create(['position' => 1, 'prompt' => 'A question?', 'recitation_text' => SCHEDULE_TEXT]);
});

function reciteForResults(array $unitIds, string $transcript): string
{
    $id = test()->postJson(route('recitations.store'), ['unit_ids' => $unitIds])->assertCreated()->json('id');

    test()->post(route('recitations.finish', $id), [
        'audio' => UploadedFile::fake()->create('recitation.webm', 10, 'audio/webm'),
        'fake_transcript' => $transcript,
    ], ['Accept' => 'application/json'])->assertOk();

    return $id;
}

test('results say how the recitation changed the schedule', function () {
    $id = reciteForResults([$this->unit->id], SCHEDULE_TEXT);

    $this->get(route('recitations.show', $id))->assertInertia(fn (Assert $page) => $page
        ->component('recitations/results')
        ->where('units.0.grade', 'good')
        ->where('units.0.counted', true)
        ->where('units.0.interval_before', null)
        ->where('units.0.interval_after', fn ($days) => is_int($days) && $days >= 1)
        ->has('units.0.next_due_on'));
});

test('a second recitation the same day is practice, and leaves the schedule alone', function () {
    reciteForResults([$this->unit->id], SCHEDULE_TEXT);
    $due = $this->unit->reviewState()->first()->due_on;

    $id = reciteForResults([$this->unit->id], SCHEDULE_TEXT);

    $this->get(route('recitations.show', $id))->assertInertia(fn (Assert $page) => $page
        ->where('units.0.counted', false)
        ->where('units.0.next_due_on', $due));
});

test('with no reviews left, the next item is a new card to learn', function () {
    $this->user->forceFill(['new_per_day' => 2])->save();
    $new = Unit::factory()->for($this->section)->for($this->user)->create(['position' => 2, 'prompt' => 'Another?', 'recitation_text' => 'Words here']);

    $id = reciteForResults([$this->unit->id], SCHEDULE_TEXT);

    $this->get(route('recitations.show', $id))->assertInertia(fn (Assert $page) => $page
        ->where('next.kind', 'learn')
        ->where('next.query.units', [$new->id])
        ->where('remaining', 1));
});

test('when everything is done, there is nothing next', function () {
    $id = reciteForResults([$this->unit->id], SCHEDULE_TEXT);

    $this->get(route('recitations.show', $id))->assertInertia(fn (Assert $page) => $page
        ->where('next', null)
        ->where('remaining', 0));
});
