<?php

namespace App\Models;

use App\Enums\Grade;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * One graded recitation of a verse or card (§8.1). Audio is never stored.
 *
 * ESV attempts have a null `target_text`; their notes quote only the words
 * that differed (§4.3).
 *
 * @property int $id
 * @property int $user_id
 * @property string $attemptable_type
 * @property int $attemptable_id
 * @property int|null $translation_id
 * @property int $threshold
 * @property float $accuracy The score, 0–100, after hints.
 * @property Grade $grade
 * @property string|null $transcript What was said for this verse or card.
 * @property string|null $target_text
 * @property string|null $summary The grader's margin note.
 * @property string|null $heresy The heresy Claude heard in it, if any, in Meaning mode.
 * @property list<array{kind: string, reference: string, context: string, said: string, counts: bool, note: string}>|null $notes
 * @property list<string>|null $hinted Words revealed by hints, in order.
 * @property string $practiced_on
 * @property bool $counted False for a second recitation the same day, which leaves the schedule alone (§3.2).
 * @property int|null $interval_before Days between reviews before this one; null on the first.
 * @property int|null $interval_after Days until the next review after this one.
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['user_id', 'translation_id', 'threshold', 'accuracy', 'grade', 'transcript', 'target_text', 'summary', 'heresy', 'notes', 'hinted', 'practiced_on', 'counted', 'interval_before', 'interval_after'])]
class Attempt extends Model
{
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
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'grade' => Grade::class,
            'threshold' => 'integer',
            'accuracy' => 'float',
            'notes' => 'array',
            'hinted' => 'array',
            'counted' => 'boolean',
            'interval_before' => 'integer',
            'interval_after' => 'integer',
        ];
    }
}
