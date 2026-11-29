<?php

namespace App\Models;

use App\Enums\Grade;
use App\Enums\Strictness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * One graded recitation (§8.1). Audio is never stored.
 *
 * ESV attempts have a null `target_text`: their word diffs, which include the
 * target words, are all that's kept and are enough to show the diff (§4.3).
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $parent_attempt_id
 * @property string $attemptable_type
 * @property int $attemptable_id
 * @property int|null $translation_id
 * @property Strictness $strictness
 * @property int $threshold
 * @property float $accuracy
 * @property Grade $grade
 * @property int $errors
 * @property int $target_words
 * @property string|null $transcript
 * @property string|null $target_text
 * @property list<array<string, mixed>> $word_diffs
 * @property array<string, mixed>|null $meaning Meaning mode's verdict (§5.3).
 * @property string $practiced_on
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['user_id', 'parent_attempt_id', 'translation_id', 'strictness', 'threshold', 'accuracy', 'grade', 'errors', 'target_words', 'transcript', 'target_text', 'word_diffs', 'meaning', 'practiced_on'])]
class Attempt extends Model
{
    /**
     * One per recitation, leaving out the verses graded within a passage. Those
     * lose their parent if the passage is deleted, but never have a transcript
     * of their own.
     *
     * @param  Builder<self>  $query
     */
    public function scopeWholeRecitations(Builder $query): void
    {
        $query->whereNull('parent_attempt_id')->whereNotNull('transcript');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function attemptable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<Attempt, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_attempt_id');
    }

    /**
     * @return HasMany<Attempt, $this>
     */
    public function unitAttempts(): HasMany
    {
        return $this->hasMany(self::class, 'parent_attempt_id');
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
            'grade' => Grade::class,
            'threshold' => 'integer',
            'accuracy' => 'float',
            'errors' => 'integer',
            'target_words' => 'integer',
            'word_diffs' => 'array',
            'meaning' => 'array',
        ];
    }
}
