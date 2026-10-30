<?php

namespace Database\Factories;

use App\Enums\TextSource;
use App\Models\Translation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Translation>
 */
class TranslationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->lexify('???')),
            'name' => fake()->words(3, true),
            'source' => TextSource::Local,
        ];
    }

    public function esv(): static
    {
        return $this->state(fn () => [
            'code' => 'ESV',
            'name' => 'English Standard Version',
            'source' => TextSource::Esv,
        ]);
    }
}
