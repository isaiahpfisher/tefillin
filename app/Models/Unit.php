<?php

namespace App\Models;

use App\Bible\Book;
use App\Bible\VerseRange;
use App\Library\BuiltInText;
use App\Models\Concerns\InCollections;
use App\Models\Concerns\Reviewable;
use Database\Factories\UnitFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * The atomic graded and scheduled item (§2): a scripture verse in one
 * translation, or one unit of a built-in or custom text.
 *
 * Only custom text is stored on the unit; see App\Library\UnitText.
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $translation_id
 * @property Book|null $book
 * @property int|null $chapter
 * @property int|null $verse
 * @property int|null $section_id
 * @property BuiltInText|null $built_in_text
 * @property int|null $item_number
 * @property int $position
 * @property string|null $prompt
 * @property string|null $recitation_text
 * @property Carbon|null $archived_at
 * @property-read int $passages_count
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['user_id', 'translation_id', 'book', 'chapter', 'verse', 'section_id', 'built_in_text', 'item_number', 'position', 'prompt', 'recitation_text'])]
class Unit extends Model
{
    /** @use HasFactory<UnitFactory> */
    use HasFactory, InCollections, Reviewable;

    public function isScripture(): bool
    {
        return $this->translation_id !== null;
    }

    /**
     * What the user sees before reciting: the reference for scripture, or
     * the custom prompt (§2). Never the recitation text.
     */
    public function promptText(): ?string
    {
        return $this->isScripture() ? $this->verseRange()?->label() : $this->prompt;
    }

    /**
     * The words of a built-in text's item, which aren't stored on the unit.
     *
     * @return array{prompt: string|null, text: string}|null
     */
    public function builtInItem(): ?array
    {
        return $this->item_number === null ? null : $this->built_in_text?->item($this->item_number);
    }

    /**
     * A built-in item's prompt comes with its words.
     *
     * @return Attribute<string|null, string|null>
     */
    protected function prompt(): Attribute
    {
        return Attribute::get(fn (?string $value) => $this->builtInItem()['prompt'] ?? $value);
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
     * @return BelongsToMany<Passage, $this>
     */
    public function passages(): BelongsToMany
    {
        return $this->belongsToMany(Passage::class)->withPivot('position');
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
            'built_in_text' => BuiltInText::class,
            'archived_at' => 'datetime',
        ];
    }
}
