<?php

namespace App\Models;

use App\Bible\Book;
use App\Bible\VerseRange;
use App\Models\Concerns\InCollections;
use App\Models\Concerns\Reviewable;
use Database\Factories\PassageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * An ordered group of units within one chapter or custom-text section,
 * reviewed as a whole on its own schedule (§2, §3.1).
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $translation_id
 * @property Book|null $book
 * @property int|null $chapter
 * @property int|null $start_verse
 * @property int|null $end_verse
 * @property int|null $section_id
 * @property Carbon|null $archived_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['user_id', 'translation_id', 'book', 'chapter', 'start_verse', 'end_verse', 'section_id'])]
class Passage extends Model
{
    /** @use HasFactory<PassageFactory> */
    use HasFactory, InCollections, Reviewable;

    public function isScripture(): bool
    {
        return $this->translation_id !== null;
    }

    /**
     * Whether this is ESV text, from the ESV API or a custom text marked as
     * ESV, so screens that show it need Crossway's notice (§4.3).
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
        if ($this->book === null || $this->chapter === null || $this->start_verse === null || $this->end_verse === null) {
            return null;
        }

        return new VerseRange($this->book, $this->chapter, $this->start_verse, $this->end_verse);
    }

    public function label(): string
    {
        return $this->verseRange()?->label()
            ?? $this->section->title
            ?? $this->section->document->title
            ?? 'Passage';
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
     * @return BelongsToMany<Unit, $this>
     */
    public function units(): BelongsToMany
    {
        return $this->belongsToMany(Unit::class)->withPivot('position')->orderByPivot('position');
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
