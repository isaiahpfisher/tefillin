<?php

namespace App\Http\Requests\Library;

use App\Enums\Strictness;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCollectionRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'strictness' => ['required', Rule::enum(Strictness::class)],
            'threshold' => ['required', 'integer', 'between:50,100'],
        ];
    }
}
