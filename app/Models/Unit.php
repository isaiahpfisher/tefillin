<?php

namespace App\Models;

use App\Bible\Book;
use App\Bible\VerseRange;
use App\Models\Concerns\Reviewable;
use Database\Factories\UnitFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * What's graded and scheduled (§2): a Bible verse in one translation, or one
 * card of a text.
 *
 * Only a text's words are stored on the unit; see App\Library\UnitText.
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $translation_id
 * @property Book|null $book
 * @property int|null $chapter
 * @property int|null $verse
 * @property int|null $section_id
 * @property int $position
 * @property string|null $prompt
 * @property string|null $recitation_text
 * @property Carbon|null $archived_at Set when an edit retires a card that has history, which is kept out of sight.
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['user_id', 'translation_id', 'book', 'chapter', 'verse', 'section_id', 'position', 'prompt', 'recitation_text'])]
class Unit extends Model
{
    /** @use HasFactory<UnitFactory> */
    use HasFactory, Reviewable;

    public function isScripture(): bool
    {
        return $this->translation_id !== null;
    }

    /**
     * What the user sees before reciting: the reference for scripture, or
     * the card's prompt (§2). Never the recitation text.
     */
    public function promptText(): ?string
    {
        return $this->isScripture() ? $this->verseRange()?->label() : $this->prompt;
    }

    /**
     * Whether this is ESV text, from the ESV API or a text marked as ESV, so
     * screens that show it need Crossway's notice (§4.3).
     */
    public function isEsv(): bool
    {
        return $this->translation?->isEsv() === true || $this->section?->document?->isEsv() === true;
    }

    public function translationCode(): ?string
    {
        return $this->translation->code ?? ($this->isEsv() ? 'ESV' : null);
    }

    public function verseRange(): ?VerseRange
    {
        if ($this->book === null || $this->chapter === null || $this->verse === null) {
            return null;
        }

        return new VerseRange($this->book, $this->chapter, $this->verse, $this->verse);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Translation, $this>
     */
    public function translation(): BelongsTo
    {
        return $this->belongsTo(Translation::class);
    }

    /**
     * @return BelongsTo<Section, $this>
     */
    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'book' => Book::class,
            'archived_at' => 'datetime',
        ];
    }
}
