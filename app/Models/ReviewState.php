<?php

namespace App\Models;

use App\Scheduling\MemoryState;
use App\Support\PracticeDay;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * The FSRS schedule of one unit or passage. It's created by the first
 * recitation (§3.3), so an item with no review state hasn't been practiced.
 *
 * @property int $id
 * @property int $user_id
 * @property string $reviewable_type
 * @property int $reviewable_id
 * @property float $stability
 * @property float $difficulty
 * @property int $interval_days
 * @property string $last_reviewed_on
 * @property string $due_on
 * @property int $reviews
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['user_id', 'stability', 'difficulty', 'interval_days', 'last_reviewed_on', 'due_on', 'reviews'])]
class ReviewState extends Model
{
    private const MATURE_AFTER_DAYS = 21;

    public function memoryState(): MemoryState
    {
        return new MemoryState($this->stability, $this->difficulty);
    }

    /**
     * Counted as "memorized" in overall progress (§8.2).
     */
    public function isMature(): bool
    {
        return $this->interval_days > self::MATURE_AFTER_DAYS;
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeDueBy(Builder $query, PracticeDay $day): void
    {
        $query->where('due_on', '<=', $day->date);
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
    public function reviewable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'stability' => 'float',
            'difficulty' => 'float',
            'interval_days' => 'integer',
            'reviews' => 'integer',
        ];
    }
}
