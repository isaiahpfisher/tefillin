<?php

use App\Bible\Book;
use App\Bible\InvalidReference;
use App\Library\AddScripture;
use App\Library\EsvLimitExceeded;
use App\Models\Passage;
use App\Models\Translation;
use App\Models\Unit;
use App\Models\User;
use App\Models\Verse;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->kjv = Translation::factory()->create(['code' => 'KJV']);
    $this->add = fn (string $input, ?Translation $translation = null) => app(AddScripture::class)($this->user, $translation ?? $this->kjv, $input);
});

/**
 * @return list<string>
 */
function passageLabels(User $user): array
{
    return $user->passages()->orderBy('id')->get()->map(fn (Passage $p) => $p->label())->all();
}

test('a single verse creates one unit and no passage', function () {
    $result = ($this->add)('John 3:16');

    expect($result->newUnits)->toBe(1)
        ->and($result->passages)->toBe([])
        ->and($this->user->units()->sole()->promptText())->toBe('John 3:16')
        ->and($this->user->passages()->count())->toBe(0);
});

test('a verse range within a chapter creates one passage over its units', function () {
    $result = ($this->add)('Rom 8:28-39');

    $passage = $this->user->passages()->sole();

    expect($result->newUnits)->toBe(12)
        ->and($result->newPassages)->toBe(1)
        ->and($passage->label())->toBe('Romans 8:28–39')
        ->and($passage->units->pluck('verse')->all())->toBe(range(28, 39))
        ->and($passage->units->pluck('pivot.position')->all())->toBe(range(1, 12));
});

test('a whole chapter creates one passage', function () {
    ($this->add)('Ps 23');

    expect(passageLabels($this->user))->toBe(['Psalm 23'])
        ->and($this->user->units()->count())->toBe(6);
});

test('a whole book creates one passage per chapter', function () {
    $result = ($this->add)('Ruth');

    expect(passageLabels($this->user))->toBe(['Ruth 1', 'Ruth 2', 'Ruth 3', 'Ruth 4'])
        ->and($result->newUnits)->toBe(85);
});

test('a range crossing chapters is split into one passage per chapter', function () {
    ($this->add)('Rom 7:24–8:2');

    expect(passageLabels($this->user))->toBe(['Romans 7:24–25', 'Romans 8:1–2'])
        ->and($this->user->units()->count())->toBe(4);
});

test('a one-verse piece of a split range is a unit without a passage', function () {
    ($this->add)('Rom 7:25–8:2');

    expect(passageLabels($this->user))->toBe(['Romans 8:1–2'])
        ->and($this->user->units()->count())->toBe(3);
});

test('several references can be added at once', function () {
    $result = ($this->add)('Rom 8:28–39; Ps 23; John 3:16');

    expect($result->newPassages)->toBe(2)
        ->and($result->newUnits)->toBe(12 + 6 + 1);
});

test('adding the same reference twice creates nothing new', function () {
    ($this->add)('Ps 23');
    $again = ($this->add)('Ps 23');

    expect($again->newUnits)->toBe(0)
        ->and($again->newPassages)->toBe(0)
        ->and($again->passages)->toHaveCount(1)
        ->and($this->user->units()->count())->toBe(6)
        ->and($this->user->passages()->count())->toBe(1);
});

test('overlapping passages share units', function () {
    ($this->add)('Rom 8:28-39');
    $result = ($this->add)('Rom 8:31-39');

    expect($result->newUnits)->toBe(0)
        ->and($result->newPassages)->toBe(1)
        ->and($this->user->units()->count())->toBe(12)
        ->and(Unit::where('verse', 31)->sole()->passages)->toHaveCount(2);
});

test('re-adding archived scripture restores it', function () {
    ($this->add)('Ps 23');
    Unit::query()->update(['archived_at' => now()]);
    Passage::query()->update(['archived_at' => now()]);

    ($this->add)('Ps 23');

    expect(Unit::active()->count())->toBe(6)
        ->and(Passage::active()->count())->toBe(1);
});

test('the same verse in another translation is a separate unit', function () {
    ($this->add)('John 3:16');
    ($this->add)('John 3:16', Translation::esv());

    expect($this->user->units()->count())->toBe(2);
});

test('libraries are per user', function () {
    ($this->add)('Ps 23');
    app(AddScripture::class)(User::factory()->create(), $this->kjv, 'Ps 23');

    expect($this->user->units()->count())->toBe(6)
        ->and(Unit::count())->toBe(12);
});

test('ESV passages over the limit are rejected and nothing is added', function () {
    expect(fn () => ($this->add)('Ps 23; Jude', Translation::esv()))
        ->toThrow(EsvLimitExceeded::class, 'Jude is 25 verses. ESV passages can be at most 12 verses (half of Jude).');

    expect(Unit::count())->toBe(0)
        ->and(Passage::count())->toBe(0);
});

test('ESV scripture within the limit is added without storing any text', function () {
    ($this->add)('Jude 24-25', Translation::esv());

    expect($this->user->passages()->sole()->label())->toBe('Jude 24–25')
        ->and(Unit::whereNotNull('recitation_text')->count())->toBe(0)
        ->and(Verse::count())->toBe(0);
});

test('verses the ESV leaves out are skipped, or refused on their own', function () {
    ($this->add)('Matt 17:20-22', Translation::esv());

    expect($this->user->passages()->sole()->units()->pluck('verse')->all())->toBe([20, 22]);

    expect(fn () => ($this->add)('John 3:16; Matt 17:21', Translation::esv()))
        ->toThrow(EsvLimitExceeded::class, 'The ESV doesn’t include Matthew 17:21.');

    expect($this->user->units()->where('book', Book::John)->exists())->toBeFalse();
});

test('other translations keep the verses the ESV leaves out', function () {
    ($this->add)('Matt 17:20-22');

    expect($this->user->units()->count())->toBe(3);
});

test('invalid input adds nothing', function () {
    expect(fn () => ($this->add)('Ps 23; Rom 99'))->toThrow(InvalidReference::class);

    expect(Unit::count())->toBe(0);
});
