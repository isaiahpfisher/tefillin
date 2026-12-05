<?php

namespace App\Http\Requests\Library;

use App\Models\Translation;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class AddScriptureRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'references' => ['required', 'string', 'max:1000'],
            'translation_id' => ['required', 'integer', Translation::choiceRule()],
            // "learn" after adding goes straight into learning it once it's added.
            'after' => ['nullable', 'in:learn'],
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
            'references.required' => 'Enter at least one reference, such as John 3:16.',
        ];
    }
}
