<?php

namespace App\Http\Controllers;

use App\Library\AddBuiltInText;
use App\Library\BuiltInText;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The catechisms and creeds that come with the app (§4.5).
 */
class BuiltInTextController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $this->user($request);

        return Inertia::render('library/texts', [
            'texts' => array_map(function (BuiltInText $text) use ($user) {
                $document = $user->documents()->active()->where('built_in_text', $text)->first();
                $added = $document?->units()->pluck('item_number')->all() ?? [];

                return [
                    'code' => $text->value,
                    'title' => $text->title(),
                    'kind' => $text->kind(),
                    'document_id' => $document?->id,
                    'items' => count($text->items()),
                    'questions' => $text->hasQuestions()
                        ? array_map(fn (int $number, array $item) => [
                            'number' => $number,
                            'question' => $item['prompt'],
                            'added' => in_array($number, $added, true),
                        ], array_keys($text->items()), $text->items())
                        : [],
                ];
            }, BuiltInText::cases()),
        ]);
    }

    public function store(Request $request, AddBuiltInText $add): RedirectResponse
    {
        $request->validate(['text' => ['required', Rule::enum(BuiltInText::class)]]);

        $text = BuiltInText::from($request->string('text')->toString());

        // Leaving out the questions adds the whole text.
        $request->validate([
            'questions' => ['nullable', Rule::prohibitedIf(! $text->hasQuestions()), 'array', 'min:1'],
            'questions.*' => ['integer', 'distinct', Rule::in(array_keys($text->items()))],
        ], [
            'questions.min' => 'Choose at least one question.',
            'questions.*.in' => 'Some of those questions don’t exist. Reload the page and try again.',
        ]);

        /** @var list<int|string>|null $chosen */
        $chosen = $request->input('questions');
        $questions = $chosen === null ? null : array_map(intval(...), $chosen);

        $add($this->user($request), $text, $questions);

        $added = $questions === null
            ? $text->title()
            : count($questions).' '.Str::plural('question', count($questions));

        Inertia::flash('toast', ['type' => 'success', 'message' => "Added {$added} to your library."]);

        return back();
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
