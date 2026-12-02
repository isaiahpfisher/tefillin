<?php

namespace App\Library;

use App\Models\Collection;
use App\Models\Document;
use App\Models\Passage;
use App\Models\ReviewState;
use App\Models\Section;
use App\Models\Unit;
use App\Models\User;
use App\Recitation\RecitationPrompts;
use App\Support\PracticeDay;
use Illuminate\Support\Facades\DB;

/**
 * A collection's mixed list of verses, passages, and documents (§4.6).
 */
class CollectionItems
{
    /**
     * Add items to the end of the list. Items already there stay where they are.
     *
     * @param  list<Unit|Passage|Document>  $items
     */
    public function add(Collection $collection, array $items): void
    {
        $position = (int) DB::table('collection_items')->where('collection_id', $collection->id)->max('position');

        DB::table('collection_items')->insertOrIgnore(array_map(function (Unit|Passage|Document $item) use ($collection, &$position) {
            return [
                'collection_id' => $collection->id,
                'item_type' => $item->getMorphClass(),
                'item_id' => $item->getKey(),
                'position' => ++$position,
            ];
        }, $items));
    }

    /**
     * What typed references add: each passage, and each verse outside a passage.
     *
     * @return list<Unit|Passage>
     */
    public function fromScripture(AddedScripture $added): array
    {
        $inPassages = [];

        foreach ($added->passages as $passage) {
            array_push($inPassages, ...$passage->units()->pluck('units.id')->all());
        }

        $verses = array_filter($added->units, fn (Unit $unit) => ! in_array($unit->id, $inPassages, true));

        return [...$added->passages, ...array_values($verses)];
    }

    /**
     * @return list<array<string, mixed>> In the order they were added.
     */
    public function rows(Collection $collection, User $user): array
    {
        $today = $user->today();

        $units = $collection->units()->active()->with(['reviewState', 'translation', 'section.document'])->get()
            ->map(fn (Unit $unit) => $this->unitRow($unit, $today));
        $passages = $collection->passages()->active()->with(['reviewState', 'translation', 'section.document'])->withCount('units')->get()
            ->map(fn (Passage $passage) => $this->passageRow($passage, $today));
        $documents = $collection->documents()->active()->get()
            ->map(fn (Document $document) => $this->documentRow($document, $today));

        return array_values($units->toBase()->concat($passages)->concat($documents)
            ->sortBy('position')
            ->map(fn (array $row) => array_diff_key($row, ['position' => null]))
            ->all());
    }

    /**
     * @return array<string, mixed>
     */
    private function unitRow(Unit $unit, PracticeDay $today): array
    {
        return [
            'type' => 'unit',
            'id' => $unit->id,
            'position' => $this->position($unit),
            'label' => RecitationPrompts::forUnit($unit),
            'detail' => $unit->translation->code ?? $unit->section?->document?->title,
            'query' => ['units' => [$unit->id]],
            'sections' => [],
            ...$this->schedule($unit->reviewState, $today),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function passageRow(Passage $passage, PracticeDay $today): array
    {
        $count = (int) $passage->getAttribute('units_count');

        return [
            'type' => 'passage',
            'id' => $passage->id,
            'position' => $this->position($passage),
            'label' => $passage->label(),
            'detail' => ($passage->translation->code ?? $passage->section?->document?->title)." · {$count} ".($count === 1 ? 'verse' : 'verses'),
            'query' => ['passage' => $passage->id],
            'sections' => [],
            ...$this->schedule($passage->reviewState, $today),
        ];
    }

    /**
     * A document is too long for one recitation (§6.1), so it's practiced by section.
     *
     * @return array<string, mixed>
     */
    private function documentRow(Document $document, PracticeDay $today): array
    {
        $sections = $document->sections()->with(['units' => fn ($query) => $query->active()->with('reviewState')])->get();
        $passages = Passage::active()->whereIn('section_id', $sections->pluck('id'))->with('reviewState')->get()->keyBy('section_id');

        $sections = $sections->filter(fn (Section $section) => $section->units->isNotEmpty());
        $untitled = $sections->count() > 1 ? 'Untitled section' : 'All items';

        return [
            'type' => 'document',
            'id' => $document->id,
            'position' => $this->position($document),
            'label' => $document->title,
            'detail' => $document->kind(),
            'can_edit' => $document->built_in_text === null,
            'query' => null,
            'sections' => array_values($sections
                ->map(function (Section $section) use ($passages, $today, $untitled) {
                    $passage = $passages->get($section->id);
                    $state = $passage !== null
                        ? $passage->reviewState
                        : $section->units->map(fn (Unit $unit) => $unit->reviewState)->filter()->sortBy('due_on')->first();

                    return [
                        'id' => $section->id,
                        'label' => $section->title ?? $untitled,
                        'item_count' => $section->units->count(),
                        'query' => $passage !== null
                            ? ['passage' => $passage->id]
                            : ['units' => $section->units->pluck('id')->all()],
                        ...$this->schedule($state, $today),
                    ];
                })
                ->all()),
            'due_on' => null,
            'is_due' => false,
        ];
    }

    private function position(Unit|Passage|Document $item): int
    {
        $pivot = $item->getRelation('pivot');

        return (int) $pivot->getAttribute('position');
    }

    /**
     * @return array{due_on: string|null, is_due: bool}
     */
    private function schedule(?ReviewState $state, PracticeDay $today): array
    {
        return [
            'due_on' => $state?->due_on,
            'is_due' => $state !== null && $state->due_on <= $today->date,
        ];
    }
}
