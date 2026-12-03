<?php

namespace App\Library;

use App\Models\Document;
use App\Models\Section;
use App\Models\Unit;
use App\Scheduling\Scheduler;
use Illuminate\Support\Facades\DB;

/**
 * Saves edits to a custom text (§4.5). An item with an id keeps its history and
 * schedule, unless the user resets the schedule. Past attempts keep the text
 * they were graded against. Split or merged items arrive without an id, so they
 * start with no history.
 *
 * An item that's gone from the list is deleted if it was never practiced. If it
 * was, it's retired out of sight, so past recitations still count on the progress views.
 */
class UpdateDocument
{
    public function __construct(
        private LibraryItems $items,
        private Scheduler $scheduler,
    ) {}

    /**
     * @param  list<array{id?: int|null, title?: string|null, units: list<array{id?: int|null, prompt?: string|null, recitation_text: string, reset_schedule?: bool|null}>}>  $sections
     */
    public function __invoke(Document $document, string $title, array $sections): void
    {
        DB::transaction(function () use ($document, $title, $sections) {
            $document->update(['title' => $title]);

            $existing = $document->sections()->with(['units' => fn ($query) => $query->active()])->get();
            $units = $existing->flatMap(fn (Section $section) => $section->units)->keyBy('id');
            $kept = [];
            $keptSections = [];

            foreach ($sections as $s => $data) {
                $section = $existing->firstWhere('id', $data['id'] ?? null)
                    ?? new Section(['document_id' => $document->id]);

                $section->fill(['title' => $data['title'] ?? null, 'position' => $s + 1])->save();
                $keptSections[] = $section->id;

                foreach ($data['units'] as $u => $unitData) {
                    $unit = $units->get($unitData['id'] ?? 0)
                        ?? new Unit(['user_id' => $document->user_id]);

                    $unit->fill([
                        'section_id' => $section->id,
                        'position' => $u + 1,
                        'prompt' => $unitData['prompt'] ?? null,
                        'recitation_text' => $unitData['recitation_text'],
                    ])->save();

                    if ($unitData['reset_schedule'] ?? false) {
                        $this->scheduler->reset($unit);
                    }

                    $kept[] = $unit->id;
                }
            }

            foreach ($units->except($kept) as $unit) {
                $this->retire($unit);
            }

            foreach ($existing->whereNotIn('id', $keptSections) as $section) {

                // Deleting a section would take its retired cards, and their
                // history, with it. Empty sections aren't shown.
                if (! $section->units()->exists()) {
                    $section->delete();
                }
            }
        });
    }

    private function retire(Unit $item): void
    {
        if ($item->attempts()->exists()) {
            $item->forceFill(['archived_at' => now()])->save();
        } else {
            $this->items->deleteUnits([$item]);
        }
    }
}
