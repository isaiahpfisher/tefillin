<?php

namespace App\Library;

use App\Models\Document;
use App\Models\Passage;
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
 * was, it's archived, so past recitations still count on the progress views.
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
            $saved = [];

            foreach ($sections as $s => $data) {
                $section = $existing->firstWhere('id', $data['id'] ?? null)
                    ?? new Section(['document_id' => $document->id]);

                $section->fill(['title' => $data['title'] ?? null, 'position' => $s + 1])->save();
                $keptSections[] = $section->id;
                $saved[] = $section;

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

            foreach ($saved as $section) {
                $this->syncPassage($document, $section);
            }

            foreach ($existing->whereNotIn('id', $keptSections) as $section) {
                $this->syncPassage($document, $section);

                // Deleting a section would take its archived items and passage,
                // and their history, with it. Empty sections aren't shown.
                if (! $section->units()->exists() && ! Passage::where('section_id', $section->id)->exists()) {
                    $section->delete();
                }
            }
        });
    }

    /**
     * Like a Bible chapter, a section of two or more items is also a passage.
     */
    private function syncPassage(Document $document, Section $section): void
    {
        $units = $section->units()->active()->pluck('id');
        $passage = Passage::where('section_id', $section->id)->first();

        if ($units->count() < 2) {
            if ($passage !== null) {
                $this->retire($passage);
            }

            return;
        }

        $passage ??= Passage::create(['user_id' => $document->user_id, 'section_id' => $section->id]);
        $passage->forceFill(['archived_at' => null])->save();

        $members = [];

        foreach ($units->values() as $index => $id) {
            $members[$id] = ['position' => $index + 1];
        }

        $passage->units()->sync($members);
    }

    private function retire(Unit|Passage $item): void
    {
        if ($item->attempts()->exists()) {
            $item->forceFill(['archived_at' => now()])->save();
        } else {
            $this->items->deleteForever([$item]);
        }
    }
}
