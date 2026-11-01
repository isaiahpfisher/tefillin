<?php

namespace App\Http\Controllers;

use App\Library\ItemInPassage;
use App\Library\LibraryItems;
use App\Models\Document;
use App\Models\Passage;
use App\Models\Unit;
use App\Models\User;
use App\Recitation\RecitationPrompts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class LibraryItemController extends Controller
{
    public function archive(Request $request, LibraryItems $items, string $type, int $id): RedirectResponse
    {
        $item = $this->item($request, $type, $id);

        try {
            $items->archive($item);
        } catch (ItemInPassage $e) {
            return $this->refused($e);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "Archived {$this->label($item)}. You can restore it from your library."]);

        return $this->afterRemoving($item);
    }

    public function restore(Request $request, LibraryItems $items, string $type, int $id): RedirectResponse
    {
        $item = $this->item($request, $type, $id);

        $items->restore($item);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Restored {$this->label($item)}."]);

        return back();
    }

    public function destroy(Request $request, LibraryItems $items, string $type, int $id): RedirectResponse
    {
        $item = $this->item($request, $type, $id);
        $label = $this->label($item);

        try {
            $items->delete($item);
        } catch (ItemInPassage $e) {
            return $this->refused($e);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "Deleted {$label}."]);

        return $this->afterRemoving($item);
    }

    /**
     * Scripture verses and passages, and whole custom texts. A custom text's
     * own items change by editing the text (§4.5).
     */
    private function item(Request $request, string $type, int $id): Unit|Passage|Document
    {
        /** @var User $user */
        $user = $request->user();

        return match ($type) {
            'unit' => $user->units()->whereNull('section_id')->findOrFail($id),
            'passage' => $user->passages()->whereNull('section_id')->findOrFail($id),
            default => $user->documents()->findOrFail($id),
        };
    }

    private function label(Unit|Passage|Document $item): string
    {
        return match (true) {
            $item instanceof Unit => RecitationPrompts::forUnit($item),
            $item instanceof Passage => $item->label(),
            default => $item->title,
        };
    }

    /**
     * Stay on the page unless that was the last thing on it.
     */
    private function afterRemoving(Unit|Passage|Document $item): RedirectResponse
    {
        if ($item instanceof Document) {
            return to_route('library.index');
        }

        $remains = Unit::active()->where([
            'user_id' => $item->user_id,
            'translation_id' => $item->translation_id,
            'book' => $item->book?->value,
            'chapter' => $item->chapter,
        ])->exists();

        return $remains ? back() : to_route('library.index');
    }

    private function refused(ItemInPassage $e): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'error', 'message' => $e->getMessage()]);

        return back();
    }
}
