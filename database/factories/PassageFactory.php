<?php

namespace Database\Factories;

use App\Bible\Book;
use App\Models\Passage;
use App\Models\Translation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Creates the passage row only; attach units in the test.
 *
 * @extends Factory<Passage>
 */
class PassageFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'translation_id' => Translation::factory(),
            'book' => Book::Romans,
            'chapter' => 8,
            'start_verse' => 28,
            'end_verse' => 39,
        ];
    }
}
