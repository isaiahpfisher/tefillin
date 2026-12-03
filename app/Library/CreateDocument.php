<?php

namespace App\Library;

use App\Models\Document;
use App\Models\Section;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Saves a reviewed text (§4.5): sections of cards, like chapters of verses.
 * Nothing is scheduled until it's first recited (§3.3).
 */
class CreateDocument
{
    /**
     * @param  list<array{title?: string|null, units: list<array{prompt?: string|null, recitation_text: string}>}>  $sections
     */
    public function __invoke(User $user, string $title, array $sections): Document
    {
        return DB::transaction(function () use ($user, $title, $sections) {
            $document = Document::create(['user_id' => $user->id, 'title' => $title]);

            foreach ($sections as $index => $data) {
                $this->createSection($user, $document, $data, $index + 1);
            }

            return $document;
        });
    }

    /**
     * @param  array{title?: string|null, units: list<array{prompt?: string|null, recitation_text: string}>}  $data
     */
    private function createSection(User $user, Document $document, array $data, int $position): void
    {
        $section = Section::create([
            'document_id' => $document->id,
            'title' => $data['title'] ?? null,
            'position' => $position,
        ]);

        foreach ($data['units'] as $index => $unit) {
            Unit::create([
                'user_id' => $user->id,
                'section_id' => $section->id,
                'position' => $index + 1,
                'prompt' => $unit['prompt'] ?? null,
                'recitation_text' => $unit['recitation_text'],
            ]);

        }
    }
}
