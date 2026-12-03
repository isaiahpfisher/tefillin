<?php

namespace App\Models;

use App\Enums\GradingMode;
use App\Enums\TextSource;
use App\Support\PracticeDay;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string $timezone
 * @property int $threshold The score needed to pass, 50–100 (§5.7).
 * @property GradingMode $grading_mode Word for word or meaning (§5.10).
 * @property int|null $default_translation_id
 * @property bool $live_feedback
 * @property int $auto_end_seconds
 * @property int $stall_seconds
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'timezone', 'threshold', 'grading_mode', 'default_translation_id', 'live_feedback', 'auto_end_seconds', 'stall_seconds', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Until they choose, recitations are graded word for word.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'grading_mode' => 'verbatim',
    ];

    /**
     * The user's current practice day (rolls over at 4:00 AM local time).
     */
    public function today(): PracticeDay
    {
        return PracticeDay::containing(now(), $this->timezone);
    }

    /**
     * The translation offered first: the user's choice, or until they make
     * one, ESV when it's on and KJV when it isn't.
     */
    public function defaultTranslation(): ?Translation
    {
        return Translation::available()->find($this->default_translation_id)
            ?? Translation::available()->where('source', TextSource::Esv)->first()
            ?? Translation::available()->where('code', 'KJV')->first()
            ?? Translation::available()->orderBy('code')->first();
    }

    /**
     * @return HasMany<Unit, $this>
     */
    public function units(): HasMany
    {
        return $this->hasMany(Unit::class);
    }

    /**
     * @return HasMany<Document, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'threshold' => 'integer',
            'grading_mode' => GradingMode::class,
            'live_feedback' => 'boolean',
            'auto_end_seconds' => 'integer',
            'stall_seconds' => 'integer',
        ];
    }
}
