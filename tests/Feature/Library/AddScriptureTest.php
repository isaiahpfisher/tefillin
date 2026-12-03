<?php

use App\Bible\Book;
use App\Bible\InvalidReference;
use App\Library\AddScripture;
use App\Library\EsvLimitExceeded;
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
function addedLabels(User $user): array
{
    return $user->units()->orderBy('book')->orderBy('chapter')->orderBy('verse')->get()->map(fn (Unit $unit) => $unit->promptText())->all();
}

test('a single verse creates one unit', function () {
    $result = ($this->add)('John 3:16');

    expect($result->newUnits)->toBe(1)
        ->and($result->units)->toHaveCount(1)
        ->and($this->user->units()->sole()->promptText())->toBe('John 3:16');
});

test('a verse range is just its verses, each on its own', function () {
    $result = ($this->add)('Rom 8:28-39');

    expect($result->newUnits)->toBe(12)
        ->and(array_map(fn (Unit $unit) => $unit->verse, $result->units))->toBe(range(28, 39))
        ->and($this->user->units()->pluck('chapter')->unique()->all())->toBe([8]);
});

test('a whole chapter adds every verse', function () {
    ($this->add)('Ps 23');

    expect(addedLabels($this->user))->toBe(array_map(fn (int $verse) => "Psalm 23:{$verse}", range(1, 6)));
});

test('a whole book adds every verse of every chapter', function () {
    $result = ($this->add)('Ruth');

    expect($result->newUnits)->toBe(85)
        ->and($this->user->units()->distinct()->pluck('chapter')->sort()->values()->all())->toBe([1, 2, 3, 4]);
});

test('a range crossing chapters adds the verses of each', function () {
    ($this->add)('Rom 7:24–8:2');

    expect(addedLabels($this->user))->toBe(['Romans 7:24', 'Romans 7:25', 'Romans 8:1', 'Romans 8:2']);
});

test('several references can be added at once', function () {
    $result = ($this->add)('Rom 8:28–39; Ps 23; John 3:16');

    expect($result->newUnits)->toBe(12 + 6 + 1)
        ->and($result->units)->toHaveCount(19);
});

test('adding the same reference twice creates nothing new', function () {
    ($this->add)('Ps 23');
    $again = ($this->add)('Ps 23');

    expect($again->newUnits)->toBe(0)
        ->and($again->units)->toHaveCount(6)
        ->and($this->user->units()->count())->toBe(6);
});

test('overlapping ranges reuse the verses already there', function () {
    ($this->add)('Rom 8:28-39');
    $result = ($this->add)('Rom 8:26-31');

    expect($result->newUnits)->toBe(2)
        ->and($result->units)->toHaveCount(6)
        ->and($this->user->units()->count())->toBe(14);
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

test('a whole short book can be added in the ESV, as Crossway allows', function () {
    ($this->add)('Jude', Translation::esv());

    expect($this->user->units()->count())->toBe(25);
});

test('ESV scripture within the limit is added without storing any text', function () {
    ($this->add)('Jude 24-25', Translation::esv());

    expect(addedLabels($this->user))->toBe(['Jude 24', 'Jude 25'])
        ->and(Unit::whereNotNull('recitation_text')->count())->toBe(0)
        ->and(Verse::count())->toBe(0);
});

test('verses the ESV leaves out are skipped, or refused on their own', function () {
    ($this->add)('Matt 17:20-22', Translation::esv());

    expect($this->user->units()->orderBy('verse')->pluck('verse')->all())->toBe([20, 22]);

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
