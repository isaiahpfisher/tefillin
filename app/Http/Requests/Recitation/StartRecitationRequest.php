<?php

namespace App\Http\Requests\Recitation;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StartRecitationRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'passage_id' => ['nullable', 'integer', 'required_without:unit_ids'],
            'unit_ids' => ['nullable', 'array', 'required_without:passage_id'],
            'unit_ids.*' => ['integer', 'distinct'],
            'collection_id' => ['nullable', 'integer'],
        ];
    }
}
