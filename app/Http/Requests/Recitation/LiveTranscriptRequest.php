<?php

namespace App\Http\Requests\Recitation;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * What the live stream has heard so far, as text (§5.9).
 */
class LiveTranscriptRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'transcript' => ['present', 'nullable', 'string', 'max:20000'],
        ];
    }
}
