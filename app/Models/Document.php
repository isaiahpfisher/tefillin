<?php

namespace App\Models;

use App\Models\Concerns\InCollections;
use Database\Factories\DocumentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Carbon;

/**
 * A custom text such as a catechism or creed (§4.5). A document without
 * named sections has a single untitled section.
 *
 * @property int $id
 * @property int $user_id
 * @property string $title
 * @property Carbon|null $archived_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['user_id', 'title'])]
class Document extends Model
{
    /** @use HasFactory<DocumentFactory> */
    use HasFactory, InCollections;

    /**
     * Whether the user has said this is ESV text, by putting "ESV" in the
     * title. Every screen that shows it needs Crossway's notice (§4.3).
     */
    public function isEsv(): bool
    {
        return preg_match('/\bESV\b/i', $this->title) === 1;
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

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'archived_at' => 'datetime',
        ];
    }
}
