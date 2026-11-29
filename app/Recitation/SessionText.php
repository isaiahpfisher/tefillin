<?php

namespace App\Recitation;

use App\Library\MissingUnitText;
use App\Library\UnitText;
use App\Models\RecitationSession;
use App\Models\Unit;
use App\Services\Esv\EsvRequestFailed;
use Illuminate\Support\Facades\Cache;

/**
 * The target text of a session, one string per unit. It stays on the server.
 *
 * ESV text is cached for the length of the recitation so live requests don't
 * call Crossway's API every two seconds, then discarded (§4.3).
 */
class SessionText
{
    private const ESV_TTL_SECONDS = 3600;

    public function __construct(private UnitText $text) {}

    /**
     * @param  non-empty-list<Unit>  $units
     * @return non-empty-list<string>
     *
     * @throws EsvRequestFailed
     * @throws MissingUnitText
     */
    public function for(RecitationSession $session, array $units): array
    {
        if (($units[0]->translation?->isEsv()) !== true) {
            return $this->resolve($units);
        }

        /** @var non-empty-list<string> */
        return Cache::store(config()->string('services.esv.cache_store'))
            ->remember($this->key($session), self::ESV_TTL_SECONDS, fn () => $this->resolve($units));
    }

    public function forget(RecitationSession $session): void
    {
        Cache::store(config()->string('services.esv.cache_store'))->forget($this->key($session));
    }

    /**
     * @param  non-empty-list<Unit>  $units
     * @return non-empty-list<string>
     */
    private function resolve(array $units): array
    {
        $texts = $this->text->forUnits($units);

        return array_map(fn (Unit $unit) => $texts[$unit->id], $units);
    }

    private function key(RecitationSession $session): string
    {
        return "recitation-text:{$session->id}";
    }
}
