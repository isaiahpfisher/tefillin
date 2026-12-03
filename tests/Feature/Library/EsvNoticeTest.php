<?php

use App\Bible\Book;
use App\Enums\Grade;
use App\Models\RecitationSession;
use App\Models\Translation;
use App\Models\Unit;
use App\Models\User;
use App\Models\Verse;
use App\Services\Esv\EsvClient;
use App\Services\Esv\FakeEsvClient;
use App\Services\Transcription\FakeTranscriber;
use App\Services\Transcription\Transcriber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

// Every screen that shows ESV text must carry the notice and name the
// translation (§4.3). KJV is here to show the notice isn't simply always on.
beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    $this->app->instance(Transcriber::class, new FakeTranscriber);
    $this->app->instance(EsvClient::class, new FakeEsvClient);

    $this->esv = Translation::esv();
    $this->kjv = Translation::factory()->create(['code' => 'KJV']);
    Verse::forceCreate(['translation_id' => $this->kjv->id, 'book' => Book::John, 'chapter' => 3, 'verse' => 16, 'text' => 'For God so loved the world']);
});

dataset('translations', [
    'ESV' => ['esv', true, 'ESV'],
    'KJV' => ['kjv', false, 'KJV'],
]);

function noticeUnit(Translation $translation): Unit
{
    return Unit::factory()->scripture(Book::John, 3, 16, $translation)->for(test()->user)->create();
}

test('the chapter page', function (string $translation, bool $isEsv, string $code) {
    noticeUnit($this->{$translation});

    $this->get(route('library.chapter', [$code, Book::John->value, 3]))->assertInertia(fn (Assert $page) => $page
        ->where('translation.is_esv', $isEsv)
        ->where('translation.code', $code));
})->with('translations');

test('the recitation page', function (string $translation, bool $isEsv, string $code) {
    $unit = noticeUnit($this->{$translation});

    $this->get(route('recitations.create', ['units' => [$unit->id]]))->assertInertia(fn (Assert $page) => $page
        ->where('is_esv', $isEsv)
        ->where('translation', $code));
})->with('translations');

test('the results page', function (string $translation, bool $isEsv, string $code) {
    $unit = noticeUnit($this->{$translation});

    $id = $this->postJson(route('recitations.store'), ['unit_ids' => [$unit->id]])->assertCreated()->json('id');
    $session = RecitationSession::findOrFail($id);

    $this->post(route('recitations.finish', $session), ['audio' => UploadedFile::fake()->create('recitation.webm', 10, 'audio/webm')], ['Accept' => 'application/json'])->assertOk();

    $this->get(route('recitations.show', $session))->assertInertia(fn (Assert $page) => $page
        ->where('is_esv', $isEsv)
        ->where('translation', $code));
})->with('translations');

test('a verse history page', function (string $translation, bool $isEsv, string $code) {
    $unit = noticeUnit($this->{$translation});

    $this->get(route('history.unit', $unit))->assertInertia(fn (Assert $page) => $page
        ->where('is_esv', $isEsv)
        ->where('translation', $code));
})->with('translations');

test('screens without the notice show references, not ESV words', function () {
    $unit = noticeUnit($this->esv);
    $unit->attempts()->create([
        'user_id' => $this->user->id,
        'translation_id' => $this->esv->id,
        'threshold' => 85,
        'accuracy' => 50.0,
        'grade' => Grade::Again,
        'transcript' => 'for god so',
        'target_text' => null,
        'summary' => 'Half of it was missed.',
        'notes' => [['kind' => 'missed', 'reference' => 'ESVSECRETWORD', 'context' => 'so ESVSECRETWORD the', 'said' => '', 'counts' => true, 'note' => 'Not said']],
        'hinted' => [],
        'practiced_on' => $this->user->today()->date,
    ]);

    foreach (['dashboard', 'library.index', 'progress.index'] as $route) {
        $this->get(route($route))->assertOk()->assertDontSee('ESVSECRETWORD')->assertDontSee('Placeholder text');
    }
});
