<?php

namespace App\Http\Requests\Library;

use App\Enums\Strictness;
use App\Grading\Normalizer;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreDocumentRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'sections' => ['required', 'array', 'min:1', 'max:200'],
            'sections.*.title' => ['nullable', 'string', 'max:255'],
            'sections.*.units' => ['required', 'array', 'min:1', 'max:1000'],
            'sections.*.units.*.prompt' => ['nullable', 'string', 'max:2000'],
            'sections.*.units.*.recitation_text' => ['required', 'string', 'max:20000'],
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
            'title.required' => 'Give this text a title.',
            'title.max' => 'Shorten the title to 255 characters or fewer.',
            'sections.max' => 'That’s too many sections. Use 200 or fewer.',
            'sections.*.title.max' => 'Shorten this section title to 255 characters or fewer.',
            'sections.*.units.max' => 'This section has too many items. Use 1,000 or fewer.',
            'sections.*.units.*.prompt.max' => 'Shorten this prompt to 2,000 characters or fewer.',
            'sections.*.units.*.recitation_text.max' => 'Shorten this text to 20,000 characters, or split it.',
            'sections.required' => 'Add some text to memorize.',
            'sections.*.units.*.recitation_text.required' => 'Add the text to recite, or delete this item.',
        ];
    }

    /**
     * Text with no words in it could never be graded.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $normalizer = app(Normalizer::class);

            foreach ($this->sections() as $s => $section) {
                foreach ($section['units'] as $u => $unit) {
                    if ($normalizer->tokens($unit['recitation_text'], Strictness::Standard) === []) {
                        $validator->errors()->add("sections.{$s}.units.{$u}.recitation_text", 'This needs at least one word to recite.');
                    }
                }
            }
        }];
    }

    /**
     * @return list<array{title?: string|null, units: list<array{prompt?: string|null, recitation_text: string}>}>
     */
    public function sections(): array
    {
        /** @var list<array{title?: string|null, units: list<array{prompt?: string|null, recitation_text: string}>}> */
        return $this->input('sections', []);
    }
}
