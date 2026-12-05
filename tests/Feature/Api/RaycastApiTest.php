<?php

use App\Bible\Book;
use App\Enums\Grade;
use App\Http\Controllers\Settings\RaycastController;
use App\Models\Document;
use App\Models\Section;
use App\Models\Translation;
use App\Models\Unit;
use App\Models\User;
use App\Models\Verse;
use App\Services\Transcription\FakeTranscriber;
use App\Services\Transcription\Transcriber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\PersonalAccessToken;

uses(RefreshDatabase::class);

const RAYCAST_SECRET = 'For God so loved the world';

beforeEach(function () {
    $this->user = User::factory()->create(['timezone' => 'America/Chicago']);
    $this->token = $this->user->createToken(RaycastController::TOKEN_NAME)->plainTextToken;

    $this->transcriber = new FakeTranscriber;
    $this->app->instance(Transcriber::class, $this->transcriber);

    $this->kjv = Translation::factory()->create(['code' => 'KJV', 'name' => 'King James Version']);
    $this->verse = Unit::factory()->scripture(Book::John, 3, 16, $this->kjv)->for($this->user)->create();
    (new Verse)->forceFill(['translation_id' => $this->kjv->id, 'book' => Book::John, 'chapter' => 3, 'verse' => 16, 'text' => RAYCAST_SECRET])->save();
});

function api(string $method, string $uri, array $data = [], ?string $token = null): TestResponse
{
    $headers = ['Accept' => 'application/json', 'Authorization' => 'Bearer '.($token ?? test()->token)];

    return test()->json($method, $uri, $data, $headers);
}

/** A tiny WAV file, as the extension uploads. */
function wavUpload(): UploadedFile
{
    return UploadedFile::fake()->create('recitation.wav', 10, 'audio/wav');
}

// Signing in.

test('the API turns away requests without a token', function () {
    $this->getJson('/api/library')->assertUnauthorized();
    $this->postJson('/api/recitations', ['unit_ids' => [$this->verse->id]])->assertUnauthorized();
});

test('the API turns away a revoked or made-up token', function () {
    api('GET', '/api/user', token: 'nonsense')->assertUnauthorized();

    $this->user->tokens()->delete();

    api('GET', '/api/user')->assertUnauthorized();
});

test('a token signs the extension in', function () {
    api('GET', '/api/user')->assertOk()->assertExactJson(['name' => $this->user->name]);
});

test('the Raycast settings page needs the password confirmed', function () {
    $this->actingAs($this->user)->get(route('raycast.edit'))->assertRedirect(route('password.confirm'));
});

test('the Raycast settings page says whether Raycast is signed in', function () {
    $this->actingAs($this->user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('raycast.edit'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/raycast')
            ->where('token.last_used_on', null)
            ->where('new_token', null)
            ->where('server', rtrim(config('app.url'), '/')));
});

test('a new token is shown once, works, and signs the old one out', function () {
    $response = $this->actingAs($this->user)->post(route('raycast.store'))->assertRedirect(route('raycast.edit'));
    $token = $response->getSession()->get('raycast_token');

    expect($token)->toBeString()
        ->and(PersonalAccessToken::where('name', RaycastController::TOKEN_NAME)->count())->toBe(1);

    // Only a hash is stored.
    expect(PersonalAccessToken::sole()->token)->not->toBe($token);

    api('GET', '/api/user', token: $token)->assertOk();
    app('auth')->forgetGuards();
    api('GET', '/api/user')->assertUnauthorized();
});

test('Raycast can be signed out', function () {
    $this->actingAs($this->user)->delete(route('raycast.destroy'))->assertRedirect(route('raycast.edit'));

    expect(PersonalAccessToken::count())->toBe(0);
});

test('deleting the account deletes its tokens', function () {
    $this->user->delete();

    expect(PersonalAccessToken::count())->toBe(0);
});

// Browsing.

test('the library comes as JSON', function () {
    $document = Document::factory()->for($this->user)->create(['title' => 'Apostles’ Creed']);
    Unit::factory()->for(Section::factory()->for($document))->for($this->user)->create();

    api('GET', '/api/library')
        ->assertOk()
        ->assertJsonPath('bible.0.code', 'KJV')
        ->assertJsonPath('bible.0.books.0.label', 'John')
        ->assertJsonPath('bible.0.books.0.chapters.0.chapter', 3)
        ->assertJsonPath('texts.0.title', 'Apostles’ Creed');
});

test('a chapter comes as JSON, with its text, as on the chapter page', function () {
    api('GET', '/api/library/KJV/'.Book::John->value.'/3')
        ->assertOk()
        ->assertJsonPath('verses.0.id', $this->verse->id)
        ->assertJsonPath('verses.0.text', RAYCAST_SECRET)
        ->assertJsonPath('verses.0.status', 'new');
});

test('a text comes as JSON', function () {
    $document = Document::factory()->for($this->user)->create();
    $unit = Unit::factory()->for(Section::factory()->for($document))->for($this->user)->create(['prompt' => 'What is prayer?']);

    api('GET', "/api/library/texts/{$document->id}")
        ->assertOk()
        ->assertJsonPath('sections.0.units.0.id', $unit->id)
        ->assertJsonPath('sections.0.units.0.prompt', 'What is prayer?');
});

test('other users’ texts and chapters look like they do not exist', function () {
    $other = User::factory()->create();
    $document = Document::factory()->for($other)->create();

    api('GET', "/api/library/texts/{$document->id}")->assertNotFound();

    $this->user->units()->delete();

    api('GET', '/api/library/KJV/'.Book::John->value.'/3')->assertNotFound();
});

// Reciting.

test('what a recitation covers never includes the text', function () {
    api('GET', '/api/recitations/new?units[]='.$this->verse->id)
        ->assertOk()
        ->assertJsonPath('title', 'John 3:16')
        ->assertJsonPath('unit_ids', [$this->verse->id])
        ->assertJsonPath('preferences.live_feedback', $this->user->live_feedback)
        ->assertDontSee('loved');
});

test('a whole recitation works with a token and no CSRF token', function () {
    $session = api('POST', '/api/recitations', ['unit_ids' => [$this->verse->id]])->assertCreated()->json('id');

    api('POST', "/api/recitations/{$session}/stream")->assertOk()->assertJsonPath('url', null);
    api('POST', "/api/recitations/{$session}/live", ['transcript' => 'For God so'])
        ->assertOk()
        ->assertDontSee('loved');
    api('POST', "/api/recitations/{$session}/hint")->assertOk()->assertJsonPath('word', 'loved');

    $this->transcriber->push(RAYCAST_SECRET, 4.0);

    $this->post("/api/recitations/{$session}/finish", ['audio' => wavUpload()], [
        'Accept' => 'application/json',
        'Authorization' => "Bearer {$this->token}",
    ])
        ->assertOk()
        ->assertJsonPath('units.0.text', RAYCAST_SECRET)
        ->assertJsonPath('units.0.said', RAYCAST_SECRET)
        ->assertJsonPath('units.0.hinted', ['loved']);

    expect($this->verse->fresh()->reviewState)->not->toBeNull();
});

test('a perfect recitation over the API is graded Good', function () {
    $session = api('POST', '/api/recitations', ['unit_ids' => [$this->verse->id]])->json('id');
    $this->transcriber->push(RAYCAST_SECRET, 4.0);

    $this->post("/api/recitations/{$session}/finish", ['audio' => wavUpload()], [
        'Accept' => 'application/json',
        'Authorization' => "Bearer {$this->token}",
    ])->assertOk()->assertJsonPath('grade', Grade::Good->value);
});

test('another user’s token can not use this user’s recitation', function () {
    $session = api('POST', '/api/recitations', ['unit_ids' => [$this->verse->id]])->json('id');
    $other = User::factory()->create()->createToken(RaycastController::TOKEN_NAME)->plainTextToken;
    app('auth')->forgetGuards();

    api('POST', "/api/recitations/{$session}/hint", token: $other)->assertNotFound();
});
