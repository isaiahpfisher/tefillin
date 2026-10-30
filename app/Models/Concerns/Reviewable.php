<?php

namespace App\Models\Concerns;

use App\Models\Attempt;
use App\Models\ReviewState;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

/**
 * For models with their own schedule and history (units and passages).
 *
 * These tables are polymorphic, so there's no foreign key to cascade.
 */
trait Reviewable
{
    public static function bootReviewable(): void
    {
        static::deleting(function (self $item) {
            $item->reviewState()->delete();
            $item->attempts()->delete();
        });
    }

    /**
     * @return MorphOne<ReviewState, $this>
     */
    public function reviewState(): MorphOne
    {
        return $this->morphOne(ReviewState::class, 'reviewable');
    }

    /**
     * @return MorphMany<Attempt, $this>
     */
    public function attempts(): MorphMany
    {
        return $this->morphMany(Attempt::class, 'attemptable');
    }
}
