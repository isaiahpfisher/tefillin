<?php

namespace App\Models;

use App\Enums\Strictness;
use App\Grading\GradingSettings;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One recitation in progress (§6). Covers at most one chapter or section, and
 * holds no scripture text.
 *
 * @property string $id
 * @property int $user_id
 * @property int|null $passage_id
 * @property int|null $collection_id
 * @property list<int> $unit_ids
 * @property Strictness $strictness
 * @property int $threshold
 * @property list<int> $hinted
 * @property int $position
 * @property array<int, array{text: string, seconds: float}>|null $answers What was heard for each card, by its place in unit_ids.
 * @property list<int>|null $attempt_ids
 * @property array{skipped: list<int>, out_of_order: list<int>, unanswered?: int}|null $outcome
 * @property Carbon|null $completed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['user_id', 'passage_id', 'collection_id', 'unit_ids', 'strictness', 'threshold', 'hinted', 'position', 'answers', 'attempt_ids', 'outcome', 'completed_at'])]
class RecitationSession extends Model
{
    use HasUlids, MassPrunable;

    public function settings(): GradingSettings
    {
        return new GradingSettings($this->strictness, $this->threshold);
    }

    public function isCompleted(): bool
    {
        return $this->completed_at !== null;
    }

    /**
     * The session's units in recitation order.
     *
     * @return non-empty-list<Unit>
     */
    public function units(): array
    {
        $units = Unit::with('translation')->whereIn('id', $this->unit_ids)->get()->keyBy('id');

        if ($this->unit_ids === []) {
            throw new \RuntimeException('A recitation needs something to recite.');
        }

        return array_map(fn (int $id) => $units->get($id) ?? throw new \RuntimeException("Unit {$id} no longer exists."), $this->unit_ids);
    }

    /**
     * Abandoned or finished sessions older than a day. An abandoned attempt
     * is discarded, not graded (§5.9).
     *
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subDay());
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Passage, $this>
     */
    public function passage(): BelongsTo
    {
        return $this->belongsTo(Passage::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'unit_ids' => 'array',
            'strictness' => Strictness::class,
            'threshold' => 'integer',
            'hinted' => 'array',
            'position' => 'integer',
            'answers' => 'array',
            'attempt_ids' => 'array',
            'outcome' => 'array',
            'completed_at' => 'datetime',
        ];
    }
}
