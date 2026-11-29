<?php

namespace App\Http\Controllers;

use App\Bible\InvalidReference;
use App\Http\Requests\Library\UpdateCollectionRequest;
use App\Library\AddScripture;
use App\Library\CollectionItems;
use App\Library\EsvLimitExceeded;
use App\Models\Collection;
use App\Models\Document;
use App\Models\Translation;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * User-made groups of verses, passages, and documents, each with its own
 * strictness and threshold (§4.6).
 */
class CollectionController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $validated = $request->validate(
            ['name' => ['required', 'string', 'max:100']],
            ['name.required' => 'Give the collection a name.'],
        );

        $collection = $user->collections()->create([
            'name' => $validated['name'],
            'strictness' => $user->strictness,
            'threshold' => $user->threshold,
        ]);

        return to_route('collections.show', $collection);
    }

    public function show(Request $request, Collection $collection, CollectionItems $items): Response
    {
        $user = $this->owner($request, $collection);

        return Inertia::render('collections/show', [
            'collection' => [
                'id' => $collection->id,
                'name' => $collection->name,
                'strictness' => $collection->strictness->value,
                'threshold' => $collection->threshold,
            ],
            'items' => $items->rows($collection, $user),
            'translations' => Translation::available()->orderBy('code')->get(['id', 'code', 'name']),
            'default_translation_id' => $user->defaultTranslation()?->id,
            'documents' => $user->documents()
                ->active()
                ->whereNotIn('id', $collection->documents()->select('documents.id'))
                ->orderBy('title')
                ->get(['id', 'title']),
        ]);
    }

    public function update(UpdateCollectionRequest $request, Collection $collection): RedirectResponse
    {
        $this->owner($request, $collection);

        $collection->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Collection saved.']);

        return back();
    }

    public function destroy(Request $request, Collection $collection): RedirectResponse
    {
        $this->owner($request, $collection);

        $collection->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Collection deleted. Its items are still in your library.']);

        return to_route('library.index');
    }

    public function addScripture(Request $request, Collection $collection, AddScripture $add, CollectionItems $items): RedirectResponse
    {
        $user = $this->owner($request, $collection);
        $request->validate(
            [
                'references' => ['required', 'string', 'max:1000'],
                'translation_id' => ['required', 'integer', Translation::choiceRule()],
            ],
            ['references.required' => 'Enter at least one reference, such as John 3:16.'],
        );

        try {
            $added = $add($user, Translation::findOrFail($request->integer('translation_id')), $request->string('references')->toString());
        } catch (InvalidReference|EsvLimitExceeded $e) {
            throw ValidationException::withMessages(['references' => $e->getMessage()]);
        }

        $items->add($collection, $items->fromScripture($added));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Added to the collection.']);

        return back();
    }

    public function addDocument(Request $request, Collection $collection, CollectionItems $items): RedirectResponse
    {
        $user = $this->owner($request, $collection);
        $request->validate(
            ['document_id' => ['required', 'integer', Rule::exists('documents', 'id')->where('user_id', $user->id)->whereNull('archived_at')]],
            ['document_id.required' => 'Choose a custom text.'],
        );

        $items->add($collection, [Document::findOrFail($request->integer('document_id'))]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Added to the collection.']);

        return back();
    }

    /**
     * Takes the item out of this collection. It stays in the library.
     */
    public function removeItem(Request $request, Collection $collection, string $type, int $id): RedirectResponse
    {
        $this->owner($request, $collection);

        DB::table('collection_items')
            ->where(['collection_id' => $collection->id, 'item_type' => $type, 'item_id' => $id])
            ->delete();

        return back();
    }

    private function owner(Request $request, Collection $collection): User
    {
        $user = $this->user($request);

        abort_unless($collection->user_id === $user->id, 404);

        return $user;
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
