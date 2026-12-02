<?php

namespace App\Library;

use App\Models\Document;
use App\Models\Passage;
use App\Models\RecitationSession;
use App\Models\Unit;
use App\Models\User;
use App\Recitation\RecitationPrompts;
use Illuminate\Support\Facades\DB;

/**
 * Archiving and deleting what's in the library.
 *
 * Archiving hides an item from the library, Today, and collections, and keeps
 * its schedule and history for when it's restored. Deleting removes all of it.
 * A passage takes its verses with it, except any another passage still needs.
 * A custom text is archived or deleted whole.
 */
class LibraryItems
{
    /**
     * @throws ItemInPassage
     */
    public function archive(Unit|Passage|Document $item): void
    {
        DB::transaction(function () use ($item) {
            $now = now();

            if ($item instanceof Document) {
                Unit::active()->whereIn('section_id', $item->sections()->select('id'))->update(['archived_at' => $now]);
                Passage::active()->whereIn('section_id', $item->sections()->select('id'))->update(['archived_at' => $now]);
            } elseif ($item instanceof Passage) {
                Unit::whereIn('id', $this->unitsOnlyIn($item, activeOnly: true))->update(['archived_at' => $now]);
            } else {
                $this->assertNotInPassage($item, activeOnly: true);
            }

            $item->forceFill(['archived_at' => $now])->save();
        });
    }

    public function restore(Unit|Passage|Document $item): void
    {
        DB::transaction(function () use ($item) {
            if ($item instanceof Document) {
                // Items retired by earlier edits stay retired.
                Unit::whereIn('section_id', $item->sections()->select('id'))->where('archived_at', $item->archived_at)->update(['archived_at' => null]);
                Passage::whereIn('section_id', $item->sections()->select('id'))->where('archived_at', $item->archived_at)->update(['archived_at' => null]);
            } elseif ($item instanceof Passage) {
                Unit::whereIn('id', $item->units()->select('units.id'))->update(['archived_at' => null]);
            }

            $item->forceFill(['archived_at' => null])->save();
        });
    }

    /**
     * @throws ItemInPassage
     */
    public function delete(Unit|Passage|Document $item): void
    {
        DB::transaction(function () use ($item) {
            if ($item instanceof Document) {
                $this->deleteForever(array_values(Passage::whereIn('section_id', $item->sections()->select('id'))->get()->all()));
                $this->deleteForever(array_values(Unit::whereIn('section_id', $item->sections()->select('id'))->get()->all()));
                $item->delete();
            } elseif ($item instanceof Passage) {
                $units = array_values(Unit::whereIn('id', $this->unitsOnlyIn($item, activeOnly: false))->get()->all());
                $item->delete();
                $this->deleteForever($units);
            } else {
                $this->assertNotInPassage($item, activeOnly: false);
                $this->deleteForever([$item]);
            }
        });
    }

    /**
     * The archived list, without what comes back along with a passage or text.
     *
     * @return list<array{type: string, id: int, label: string, detail: string|null}>
     */
    public function archivedRows(User $user): array
    {
        $documents = $user->documents()->whereNotNull('archived_at')->orderBy('title')->get()
            ->map(fn (Document $document) => ['type' => 'document', 'id' => $document->id, 'label' => $document->title, 'detail' => $document->kind()]);

        $passages = $user->passages()->whereNotNull('archived_at')->whereNull('section_id')->with('translation')->orderBy('book')->orderBy('chapter')->orderBy('start_verse')->get()
            ->map(fn (Passage $passage) => ['type' => 'passage', 'id' => $passage->id, 'label' => $passage->label(), 'detail' => $passage->translation?->code]);

        $units = $user->units()->whereNotNull('archived_at')->whereNull('section_id')->whereDoesntHave('passages')->with('translation')->orderBy('book')->orderBy('chapter')->orderBy('verse')->get()
            ->map(fn (Unit $unit) => ['type' => 'unit', 'id' => $unit->id, 'label' => RecitationPrompts::forUnit($unit), 'detail' => $unit->translation?->code]);

        return array_values($passages->toBase()->concat($units)->concat($documents)->all());
    }

    /**
     * @throws ItemInPassage
     */
    private function assertNotInPassage(Unit $unit, bool $activeOnly): void
    {
        $passage = $unit->passages()->when($activeOnly, fn ($query) => $query->whereNull('passages.archived_at'))->first();

        if ($passage !== null) {
            throw new ItemInPassage("This verse is part of {$passage->label()}. Archive or delete the passage instead.");
        }
    }

    /**
     * @return list<int>
     */
    private function unitsOnlyIn(Passage $passage, bool $activeOnly): array
    {
        return array_values($passage->units()
            ->whereDoesntHave('passages', fn ($query) => $query
                ->where('passages.id', '!=', $passage->id)
                ->when($activeOnly, fn ($active) => $active->whereNull('passages.archived_at')))
            ->pluck('units.id')
            ->all());
    }

    /**
     * Model by model so schedules, history, and collection memberships go too.
     * Recitations that mention a deleted verse can no longer be opened.
     *
     * @param  list<Unit|Passage>  $items
     */
    public function deleteForever(array $items): void
    {
        if ($items === []) {
            return;
        }

        $userId = $items[0]->user_id;
        $unitIds = [];

        foreach ($items as $item) {
            if ($item instanceof Unit) {
                $unitIds[] = $item->id;
            }

            $item->delete();
        }

        if ($unitIds !== []) {
            RecitationSession::where('user_id', $userId)->get()
                ->filter(fn (RecitationSession $session) => array_intersect($session->unit_ids, $unitIds) !== [])
                ->each(fn (RecitationSession $session) => $session->delete());
        }
    }
}
