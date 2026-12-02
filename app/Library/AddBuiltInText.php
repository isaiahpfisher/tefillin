<?php

namespace App\Library;

use App\Models\Document;
use App\Models\Passage;
use App\Models\Section;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Adds a built-in text to a user's library (§4.5): a whole creed, or any
 * questions from a catechism.
 *
 * | Addition  | Result                                     |
 * | --------- | ------------------------------------------ |
 * | Creed     | One passage                                |
 * | Questions | One unit each, no passage, as with a verse |
 *
 * As with scripture, what's already there is reused (and unarchived), so
 * adding the same thing twice changes nothing.
 */
class AddBuiltInText
{
    public function __construct(private LibraryItems $items) {}

    /**
     * @param  list<int>|null  $questions  Which questions, by number, or null for all of them. Ignored for a creed.
     */
    public function __invoke(User $user, BuiltInText $text, ?array $questions = null): Document
    {
        return DB::transaction(function () use ($user, $text, $questions) {
            $document = Document::firstOrCreate(
                ['user_id' => $user->id, 'built_in_text' => $text],
                ['title' => $text->title()],
            );

            if ($document->archived_at !== null) {
                $this->items->restore($document);
            }

            $section = Section::firstOrCreate(['document_id' => $document->id, 'position' => 1]);
            $numbers = array_keys($text->items());

            if ($text->hasQuestions() && $questions !== null) {
                $numbers = array_intersect($numbers, $questions);
            }

            foreach (array_diff($numbers, $section->units()->pluck('item_number')->all()) as $number) {
                // Its place in the whole text, so questions stay in order
                // however they're added, and gaps between them are known.
                Unit::create([
                    'user_id' => $user->id,
                    'section_id' => $section->id,
                    'built_in_text' => $text,
                    'item_number' => $number,
                    'position' => $number,
                ]);
            }

            if (! $text->hasQuestions()) {
                Passage::firstOrCreate(['user_id' => $user->id, 'section_id' => $section->id])
                    ->units()
                    ->sync($section->units()->get()->mapWithKeys(fn (Unit $unit) => [$unit->id => ['position' => $unit->position]])->all());
            }

            return $document;
        });
    }
}
