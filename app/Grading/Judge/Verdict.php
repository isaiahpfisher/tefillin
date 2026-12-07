<?php

namespace App\Grading\Judge;

/**
 * The judge's verdict on one verse or card.
 */
final readonly class Verdict
{
    /**
     * @param  int  $score  How fully and faithfully it was recalled, 0–100.
     * @param  string  $said  The part of the transcript that belongs to this item.
     * @param  string  $summary  A short margin note for the user.
     * @param  list<Note>  $notes  Every difference, in the order of the text.
     * @param  string|null  $heresy  The heresy what was said teaches, named with a few words on why, or null.
     */
    public function __construct(
        public int $score,
        public string $said,
        public string $summary,
        public array $notes = [],
        public ?string $heresy = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $notes = is_array($data['notes'] ?? null) ? $data['notes'] : [];

        return new self(
            max(0, min(100, (int) round((float) ($data['score'] ?? 0)))),
            trim((string) ($data['said'] ?? '')),
            trim((string) ($data['summary'] ?? '')),
            array_values(array_map(fn ($note) => Note::fromArray((array) $note), array_filter($notes, is_array(...)))),
            trim((string) ($data['heresy'] ?? '')) ?: null,
        );
    }

    /**
     * @return list<Note>
     */
    public function counted(): array
    {
        return array_values(array_filter($this->notes, fn (Note $note) => $note->counts));
    }
}
