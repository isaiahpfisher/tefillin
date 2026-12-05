<?php

namespace App\Http\Requests\Recitation;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * An audio upload from MediaRecorder. Browsers differ: Chrome and Firefox send
 * WebM or Ogg, Safari MP4, and audio-only files can be detected as video (§12).
 */
class RecitationAudioRequest extends FormRequest
{
    /** Whisper's upload limit, in kilobytes. */
    private const MAX_KILOBYTES = 25 * 1024;

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'audio' => [$this->audioRule(), 'file', 'max:'.self::MAX_KILOBYTES, 'mimetypes:audio/*,video/webm,video/mp4,application/ogg'],
            'card' => ['nullable', 'integer', 'min:0'],
            // The user didn't know this card's answer, so there's no audio.
            'skipped' => ['nullable', 'boolean'],
            // How many cards were answered, when each was sent on its own.
            'answered' => ['nullable', 'integer', 'min:1'],
            'fake_transcript' => ['nullable', 'string', 'max:20000'],
        ];
    }

    private function audioRule(): string
    {
        return match (true) {
            $this->routeIs('recitations.hint', 'api.recitations.hint') => 'nullable',
            $this->routeIs('recitations.answer', 'api.recitations.answer') && $this->boolean('skipped') => 'nullable',
            $this->routeIs('recitations.finish', 'api.recitations.finish') => 'required_without:answered',
            default => 'required',
        };
    }
}
