<?php

namespace App\Http\Requests\Library;

use App\Models\Document;
use App\Models\Unit;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

class UpdateDocumentRequest extends StoreDocumentRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Document $document */
        $document = $this->route('document');
        $sections = $document->sections()->select('sections.id');

        return [
            ...parent::rules(),
            'sections.*.id' => ['nullable', 'integer', 'distinct', Rule::in($document->sections()->pluck('id')->all())],
            'sections.*.units.*.id' => ['nullable', 'integer', 'distinct', Rule::in(Unit::active()->whereIn('section_id', $sections)->pluck('id')->all())],
            'sections.*.units.*.reset_schedule' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return list<array{id?: int|null, title?: string|null, units: list<array{id?: int|null, prompt?: string|null, recitation_text: string, reset_schedule?: bool|null}>}>
     */
    public function sections(): array
    {
        /** @var list<array{id?: int|null, title?: string|null, units: list<array{id?: int|null, prompt?: string|null, recitation_text: string, reset_schedule?: bool|null}>}> */
        return $this->input('sections', []);
    }
}
