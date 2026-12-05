<?php

namespace App\Models;

use App\Learning\MemoryAidWriter;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A stored memory aid for one verse or card (§6.6).
 *
 * @phpstan-import-type Aid from MemoryAidWriter
 *
 * @property int $id
 * @property int $unit_id
 * @property string $text_hash
 * @property Aid $aid
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['unit_id', 'text_hash', 'aid'])]
class MemoryAid extends Model
{
    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['aid' => 'array'];
    }
}
