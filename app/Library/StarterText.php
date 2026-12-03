<?php

namespace App\Library;

use RuntimeException;

/**
 * The catechisms and creeds that come with the app (§4.5), in the order
 * they're listed. Like the KJV, each is public domain, the same for everyone,
 * and can't be edited. The words are in resources/data/texts.
 *
 * Items are numbered from 1, so a question in the catechism has its usual
 * number. Schedules and history depend on these
 * values and numbers, so never change them. Correcting an item's words is
 * fine, and corrects it for everyone.
 */
enum BuiltInText: string
{
    case ApostlesCreed = 'apostles-creed';
    case NiceneCreed = 'nicene-creed';
    case AthanasianCreed = 'athanasian-creed';
    case ChalcedonianDefinition = 'chalcedonian-definition';
    case ShorterCatechism = 'westminster-shorter-catechism';

    public function title(): string
    {
        return $this->data()['title'];
    }

    /**
     * Questions are added one by one, like verses. A creed is added whole.
     */
    public function hasQuestions(): bool
    {
        return $this === self::ShorterCatechism;
    }

    public function kind(): string
    {
        return $this->hasQuestions() ? 'Catechism' : 'Creed';
    }

    /**
     * @return array<int, array{prompt: string|null, text: string}> By number.
     */
    public function items(): array
    {
        return $this->data()['items'];
    }

    /**
     * @return array{prompt: string|null, text: string}|null
     */
    public function item(int $number): ?array
    {
        return $this->items()[$number] ?? null;
    }

    /**
     * @return array{title: string, items: array<int, array{prompt: string|null, text: string}>}
     */
    private function data(): array
    {
        /** @var array<string, array{title: string, items: array<int, array{prompt: string|null, text: string}>}> $loaded */
        static $loaded = [];

        return $loaded[$this->value] ??= $this->load();
    }

    /**
     * @return array{title: string, items: array<int, array{prompt: string|null, text: string}>}
     */
    private function load(): array
    {
        $path = dirname(__DIR__, 2)."/resources/data/texts/{$this->value}.json";
        $contents = file_get_contents($path);

        if ($contents === false) {
            throw new RuntimeException("Cannot read {$path}.");
        }

        /** @var array{title: string, items: non-empty-list<array{prompt: string|null, text: string}>} $data */
        $data = json_decode($contents, true, flags: JSON_THROW_ON_ERROR);

        return [
            'title' => $data['title'],
            'items' => array_combine(range(1, count($data['items'])), $data['items']),
        ];
    }
}
