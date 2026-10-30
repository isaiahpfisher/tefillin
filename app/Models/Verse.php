<?php

namespace App\Models;

use App\Bible\Book;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Public-domain verse text. ESV text never lives here (§4.3).
 *
 * @property int $id
 * @property int $translation_id
 * @property Book $book
 * @property int $chapter
 * @property int $verse
 * @property string $text
 */
class Verse extends Model
{
    public $timestamps = false;

    /**
     * @return BelongsTo<Translation, $this>
     */
    public function translation(): BelongsTo
    {
        return $this->belongsTo(Translation::class);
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
        ];
    }
}
