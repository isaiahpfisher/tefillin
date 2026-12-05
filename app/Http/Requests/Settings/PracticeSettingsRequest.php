<?php

namespace App\Http\Requests\Settings;

use App\Enums\GradingMode;
use App\Enums\ReviewPace;
use App\Models\Translation;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PracticeSettingsRequest extends FormRequest
{
    /**
     * An unticked checkbox isn't submitted at all.
     */
    protected function prepareForValidation(): void
    {
        $this->merge(['live_feedback' => $this->boolean('live_feedback')]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'default_translation_id' => ['required', 'integer', Translation::choiceRule()],
            'grading_mode' => ['required', Rule::enum(GradingMode::class)],
            'threshold' => ['required', 'integer', 'between:50,100'],
            'live_feedback' => ['required', 'boolean'],
            'auto_end_seconds' => ['required', 'integer', 'between:1,5'],
            'stall_seconds' => ['required', 'integer', 'between:10,60'],
            'new_per_day' => ['required', 'integer', 'between:0,5'],
            'review_pace' => ['required', Rule::enum(ReviewPace::class)],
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
            'auto_end_seconds.between' => 'Choose between 1 and 5 seconds.',
            'stall_seconds.between' => 'Choose between 10 and 60 seconds.',
            'new_per_day.between' => 'Choose between 0 and 5 a day.',
        ];
    }
}
