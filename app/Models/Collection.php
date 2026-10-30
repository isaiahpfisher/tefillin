<?php

namespace App\Models;

use App\Enums\Strictness;
use App\Grading\GradingSettings;
use Database\Factories\CollectionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Support\Carbon;

/**
 * A user-created named group of units, passages, and documents that
 * carries its own grading settings (§2, §4.6).
 *
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property Strictness $strictness
 * @property int $threshold
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['user_id', 'name', 'strictness', 'threshold'])]
class Collection extends Model
{
    /** @use HasFactory<CollectionFactory> */
    use HasFactory;

    public function settings(): GradingSettings
    {
        return new GradingSettings($this->strictness, $this->threshold);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return MorphToMany<Unit, $this>
     */
    public function units(): MorphToMany
    {
        return $this->items(Unit::class);
    }

    /**
     * @return MorphToMany<Passage, $this>
     */
    public function passages(): MorphToMany
    {
        return $this->items(Passage::class);
    }

    /**
     * @return MorphToMany<Document, $this>
     */
    public function documents(): MorphToMany
    {
        return $this->items(Document::class);
    }

    /**
     * @template TItem of Model
     *
     * @param  class-string<TItem>  $class
     * @return MorphToMany<TItem, $this>
     */
    private function items(string $class): MorphToMany
    {
        return $this->morphedByMany($class, 'item', 'collection_items')->withPivot('position');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'strictness' => Strictness::class,
            'threshold' => 'integer',
        ];
    }
}
