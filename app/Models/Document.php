<?php

namespace App\Models;

use Database\Factories\DocumentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Carbon;

/**
 * A text the user memorizes, such as a catechism, a creed, or a prayer
 * (§4.5). It has sections of cards, the way a book has chapters of verses. A
 * text without named sections has a single untitled one.
 *
 * @property int $id
 * @property int $user_id
 * @property string $title
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['user_id', 'title'])]
class Document extends Model
{
    /** @use HasFactory<DocumentFactory> */
    use HasFactory;

    /**
     * Whether the user has said this is ESV text, by putting "ESV" in the
     * title. Every screen that shows it needs Crossway's notice (§4.3).
     */
    public function isEsv(): bool
    {
        return preg_match('/\bESV\b/i', $this->title) === 1;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<Section, $this>
     */
    public function sections(): HasMany
    {
        return $this->hasMany(Section::class)->orderBy('position');
    }

    /**
     * @return HasManyThrough<Unit, Section, $this>
     */
    public function units(): HasManyThrough
    {
        return $this->hasManyThrough(Unit::class, Section::class)
            ->orderBy('sections.position')
            ->orderBy('units.position');
    }
}
