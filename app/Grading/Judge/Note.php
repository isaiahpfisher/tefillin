<?php

namespace App\Grading\Judge;

/**
 * One difference between an item's text and what was said for it. Forgiven
 * differences, such as "thee" for "you", are kept too, with counts false, so
 * the results can show why they didn't matter.
 */
final readonly class Note
{
    /**
     * @param  string  $reference  The words of the text that differ. For an addition, the word before it.
     * @param  string  $context  The reference with a word or two either side, so it can be found in the text.
     */
    public function __construct(
        public NoteKind $kind,
        public string $reference,
        public string $context,
        public string $said,
        public bool $counts,
        public string $note,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            NoteKind::tryFrom((string) ($data['kind'] ?? '')) ?? NoteKind::Changed,
            trim((string) ($data['reference'] ?? '')),
            trim((string) ($data['context'] ?? $data['reference'] ?? '')),
            trim((string) ($data['said'] ?? '')),
            (bool) ($data['counts'] ?? true),
            trim((string) ($data['note'] ?? '')),
        );
    }

    /**
     * @return array{kind: string, reference: string, context: string, said: string, counts: bool, note: string}
     */
    public function toArray(): array
    {
        return [
            'kind' => $this->kind->value,
            'reference' => $this->reference,
            'context' => $this->context,
            'said' => $this->said,
            'counts' => $this->counts,
            'note' => $this->note,
        ];
    }
}
