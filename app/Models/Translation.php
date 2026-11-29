<?php

namespace App\Models;

use App\Enums\TextSource;
use Database\Factories\TranslationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property TextSource $source
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['code', 'name', 'source'])]
class Translation extends Model
{
    /** @use HasFactory<TranslationFactory> */
    use HasFactory;

    public static function esv(): self
    {
        return self::firstOrCreate(['code' => 'ESV'], ['name' => 'English Standard Version', 'source' => TextSource::Esv]);
    }

    /**
     * ESV needs an API account, so it's off unless it's switched on (§4.3).
     */
    public static function esvEnabled(): bool
    {
        return config()->boolean('services.esv.enabled');
    }

    /**
     * The translations a user can choose.
     *
     * @param  Builder<self>  $query
     */
    public function scopeAvailable(Builder $query): void
    {
        if (! self::esvEnabled()) {
            $query->where('source', '!=', TextSource::Esv);
        }
    }

    /**
     * Validates a translation id the user chose.
     */
    public static function choiceRule(): Exists
    {
        $rule = Rule::exists('translations', 'id');

        return self::esvEnabled() ? $rule : $rule->whereNot('source', TextSource::Esv->value);
    }

    public function isEsv(): bool
    {
        return $this->source === TextSource::Esv;
    }

    /**
     * @return HasMany<Verse, $this>
     */
    public function verses(): HasMany
    {
        return $this->hasMany(Verse::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source' => TextSource::class,
        ];
    }
}
