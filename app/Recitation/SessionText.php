<?php

namespace App\Recitation;

use App\Library\MissingUnitText;
use App\Library\UnitText;
use App\Models\RecitationSession;
use App\Models\Unit;
use App\Services\Esv\EsvRequestFailed;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;

/**
 * The target text of a session, one string per unit. It stays on the server.
 *
 * ESV text is cached for the length of the recitation so live requests don't
 * call Crossway's API every two seconds, then discarded (§4.3). Crossway
 * allows at most 500 cached verses, across every recitation at once, so past
 * that a recitation fetches its text each time instead.
 */
class SessionText
{
    private const ESV_TTL_SECONDS = 3600;

    public const MAX_CACHED_ESV_VERSES = 500;

    private const LEDGER = 'recitation-text:esv-verses';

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

        /** @var non-empty-list<string>|null $cached */
        $cached = $this->cache()->get($this->key($session));

        if ($cached !== null) {
            return $cached;
        }

        $texts = $this->resolve($units);
        $this->cacheEsv($session, $texts);

        return $texts;
    }

    public function forget(RecitationSession $session): void
    {
        Cache::lock(self::LEDGER, 5)->block(3, function () use ($session) {
            $ledger = $this->ledger();
            unset($ledger[$this->key($session)]);
            $this->cache()->put(self::LEDGER, $ledger, self::ESV_TTL_SECONDS);
            $this->cache()->forget($this->key($session));
        });
    }

    /**
     * Each scripture unit is one verse.
     *
     * @param  non-empty-list<string>  $texts
     */
    private function cacheEsv(RecitationSession $session, array $texts): void
    {
        Cache::lock(self::LEDGER, 5)->block(3, function () use ($session, $texts) {
            $ledger = $this->ledger();

            if (array_sum(array_column($ledger, 'verses')) + count($texts) > self::MAX_CACHED_ESV_VERSES) {
                return;
            }

            $ledger[$this->key($session)] = ['verses' => count($texts), 'until' => now()->addSeconds(self::ESV_TTL_SECONDS)->getTimestamp()];
            $this->cache()->put($this->key($session), $texts, self::ESV_TTL_SECONDS);
            $this->cache()->put(self::LEDGER, $ledger, self::ESV_TTL_SECONDS);
        });
    }

    /**
     * Cached recitations that haven't expired: cache key => verses held.
     *
     * @return array<string, array{verses: int, until: int}>
     */
    private function ledger(): array
    {
        /** @var array<string, array{verses: int, until: int}> $ledger */
        $ledger = $this->cache()->get(self::LEDGER, []);

        return array_filter($ledger, fn (array $entry) => $entry['until'] > now()->getTimestamp());
    }

    private function cache(): Repository
    {
        return Cache::store(config()->string('services.esv.cache_store'));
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
