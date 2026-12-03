<?php

namespace App\Library;

use App\Models\Document;
use App\Models\RecitationSession;
use App\Models\Unit;
use Illuminate\Support\Facades\DB;

/**
 * Removing things from the library. Their schedules and history go too, and
 * any recitation of them that's still open.
 */
class LibraryItems
{
    /**
     * @param  list<Unit>  $units
     */
    public function deleteUnits(array $units): void
    {
        if ($units === []) {
            return;
        }

        DB::transaction(function () use ($units) {
            $ids = array_map(fn (Unit $unit) => $unit->id, $units);

            foreach ($units as $unit) {
                $unit->delete();
            }

            RecitationSession::where('user_id', $units[0]->user_id)->get()
                ->filter(fn (RecitationSession $session) => array_intersect($session->unit_ids, $ids) !== [])
                ->each(fn (RecitationSession $session) => $session->delete());
        });
    }

    public function deleteDocument(Document $document): void
    {
        DB::transaction(function () use ($document) {
            $this->deleteUnits(array_values(Unit::whereIn('section_id', $document->sections()->select('id'))->get()->all()));
            $document->delete();
        });
    }
}
