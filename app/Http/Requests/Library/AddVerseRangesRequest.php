<?php

namespace App\Http\Requests\Library;

use App\Bible\Book;
use App\Bible\VerseRange;
use App\Models\Translation;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class AddVerseRangesRequest extends FormRequest
{
    private const MAX_RANGES = 500;

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'translation_id' => ['required', 'integer', Translation::choiceRule()],
            'ranges' => ['required', 'array', 'max:'.self::MAX_RANGES],
            'ranges.*.book' => ['required', 'integer'],
            'ranges.*.chapter' => ['required', 'integer'],
            'ranges.*.from' => ['required', 'integer'],
            'ranges.*.to' => ['required', 'integer'],
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'ranges.required' => 'Choose at least one chapter or verse.',
            'ranges.max' => 'That’s a lot at once. Add up to '.self::MAX_RANGES.' selections at a time.',
        ];
    }

    /**
     * @return list<VerseRange>
     *
     * @throws ValidationException
     */
    public function verseRanges(): array
    {
        /** @var list<array{book: int, chapter: int, from: int, to: int}> $ranges */
        $ranges = $this->validated('ranges');

        try {
            return array_map(fn (array $range) => new VerseRange(
                Book::tryFrom((int) $range['book']) ?? throw new InvalidArgumentException('Unknown book.'),
                (int) $range['chapter'],
                (int) $range['from'],
                (int) $range['to'],
            ), $ranges);
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['ranges' => 'Some of those verses don’t exist. Reload the page and try again.']);
        }
    }
}
