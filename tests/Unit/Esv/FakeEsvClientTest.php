<?php

use App\Services\Esv\FakeEsvClient;

test('it returns placeholder text for every verse in the range', function () {
    $verses = (new FakeEsvClient)->verses('Romans', 8, 28, 30);

    expect($verses)->toHaveKeys([28, 29, 30])
        ->toHaveCount(3)
        ->and($verses[29])->toBe('Placeholder text for Romans chapter 8 verse 29.');
});

test('it is deterministic', function () {
    $client = new FakeEsvClient;

    expect($client->verses('John', 3, 16, 16))->toBe($client->verses('John', 3, 16, 16));
});
