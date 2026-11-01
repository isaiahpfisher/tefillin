<?php

namespace App\Models;

use App\Enums\Strictness;
use App\Grading\GradingSettings;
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
 * @property Strictness $strictness
 * @property int $threshold
 * @property int|null $default_translation_id
 * @property bool $live_feedback
 * @property int $auto_end_seconds
 * @property int $stall_seconds
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'timezone', 'strictness', 'threshold', 'default_translation_id', 'live_feedback', 'auto_end_seconds', 'stall_seconds', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The user's current practice day (rolls over at 4:00 AM local time).
     */
    public function today(): PracticeDay
    {
        return PracticeDay::containing(now(), $this->timezone);
    }

    /**
     * Grading settings for items that aren't in any collection (§4.6).
     */
    public function gradingDefaults(): GradingSettings
    {
        return new GradingSettings($this->strictness, $this->threshold);
    }

    /**
     * The translation offered first: the user's choice, or KJV until they make one.
     */
    public function defaultTranslation(): ?Translation
    {
        return Translation::find($this->default_translation_id)
            ?? Translation::where('code', 'KJV')->first()
            ?? Translation::orderBy('code')->first();
    }

    /**
     * @return HasMany<Unit, $this>
     */
    public function units(): HasMany
    {
        return $this->hasMany(Unit::class);
    }

    /**
     * @return HasMany<Passage, $this>
     */
    public function passages(): HasMany
    {
        return $this->hasMany(Passage::class);
    }

    /**
     * @return HasMany<Document, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    /**
     * @return HasMany<Collection, $this>
     */
    public function collections(): HasMany
    {
        return $this->hasMany(Collection::class);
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
            'strictness' => Strictness::class,
            'threshold' => 'integer',
            'live_feedback' => 'boolean',
            'auto_end_seconds' => 'integer',
            'stall_seconds' => 'integer',
        ];
    }
}
