<?php

namespace Database\Factories;

use App\Bible\Book;
use App\Models\Section;
use App\Models\Translation;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Defaults to a custom-text unit; use scripture() for a verse.
 *
 * @extends Factory<Unit>
 */
class UnitFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'section_id' => Section::factory(),
            // Custom units belong to their document's owner.
            'user_id' => fn (array $attributes) => $attributes['section_id'] !== null
                ? Section::whereKey($attributes['section_id'])->firstOrFail()->document->user_id
                : User::factory(),
            'position' => 0,
            'prompt' => fake()->sentence().'?',
            'recitation_text' => fake()->sentence(),
        ];
    }

    public function scripture(Book $book, int $chapter, int $verse, ?Translation $translation = null): static
    {
        return $this->state(fn () => [
            'section_id' => null,
            'translation_id' => $translation ?? Translation::factory(),
            'book' => $book,
            'chapter' => $chapter,
            'verse' => $verse,
            'prompt' => null,
            'recitation_text' => null,
        ]);
    }
}
