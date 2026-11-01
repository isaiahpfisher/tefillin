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
            'audio' => [$this->routeIs('recitations.hint') ? 'nullable' : 'required', 'file', 'max:'.self::MAX_KILOBYTES, 'mimetypes:audio/*,video/webm,video/mp4,application/ogg'],
            'fake_transcript' => ['nullable', 'string', 'max:20000'],
        ];
    }
}
