<?php

namespace App\Library;

use RuntimeException;

/**
 * Catechisms and creeds anyone can start from (§4.5). Adding one copies its
 * words into an ordinary text the user owns, like one they pasted in. The
 * words are in resources/data/texts, public domain, with the spellings a
 * transcriber writes.
 */
enum StarterText: string
{
    case ApostlesCreed = 'apostles-creed';
    case NiceneCreed = 'nicene-creed';
    case AthanasianCreed = 'athanasian-creed';
    case ChalcedonianDefinition = 'chalcedonian-definition';
    case ShorterCatechism = 'westminster-shorter-catechism';

    /** A long catechism is split into sections of this many questions, so each can be practiced in one sitting. */
    private const QUESTIONS_PER_SECTION = 10;

    public function title(): string
    {
        return $this->data()['title'];
    }

    public function kind(): string
    {
        return $this === self::ShorterCatechism ? 'Catechism' : 'Creed';
    }

    /**
     * A sentence about what it is, for choosing one.
     */
    public function description(): string
    {
        return match ($this) {
            self::ApostlesCreed => 'The oldest summary of the faith, in three parts.',
            self::NiceneCreed => 'The creed of AD 381, as Protestant churches say it.',
            self::AthanasianCreed => 'On the Trinity and the person of Christ.',
            self::ChalcedonianDefinition => 'On Christ, truly God and truly man (AD 451).',
            self::ShorterCatechism => '107 questions and answers, in sections of ten.',
        };
    }

    /**
     * @return non-empty-list<array{prompt: string|null, text: string}>
     */
    public function items(): array
    {
        return $this->data()['items'];
    }

    /**
     * Sections as the text editor saves them.
     *
     * @return non-empty-list<array{title: string|null, units: non-empty-list<array{prompt: string|null, recitation_text: string}>}>
     */
    public function sections(): array
    {
        $units = array_map(fn (array $item) => ['prompt' => $item['prompt'], 'recitation_text' => $item['text']], $this->items());

        if (count($units) <= self::QUESTIONS_PER_SECTION) {
            return [['title' => null, 'units' => $units]];
        }

        $sections = [];

        foreach (array_chunk($units, self::QUESTIONS_PER_SECTION) as $index => $chunk) {
            $first = $index * self::QUESTIONS_PER_SECTION + 1;
            $sections[] = ['title' => 'Questions '.$first.'–'.($first + count($chunk) - 1), 'units' => $chunk];
        }

        return $sections;
    }

    /**
     * @return array{title: string, items: non-empty-list<array{prompt: string|null, text: string}>}
     */
    private function data(): array
    {
        /** @var array<string, array{title: string, items: non-empty-list<array{prompt: string|null, text: string}>}> $loaded */
        static $loaded = [];

        return $loaded[$this->value] ??= $this->load();
    }

    /**
     * @return array{title: string, items: non-empty-list<array{prompt: string|null, text: string}>}
     */
    private function load(): array
    {
        $path = dirname(__DIR__, 2)."/resources/data/texts/{$this->value}.json";
        $contents = file_get_contents($path);

        if ($contents === false) {
            throw new RuntimeException("Cannot read {$path}.");
        }

        /** @var array{title: string, items: non-empty-list<array{prompt: string|null, text: string}>} */
        return json_decode($contents, true, flags: JSON_THROW_ON_ERROR);
    }
}
