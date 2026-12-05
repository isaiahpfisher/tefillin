<?php

namespace App\Finding;

use Closure;

/**
 * For tests and development without a Claude key. Queued results are used
 * first; otherwise a few well-known topics are matched by keyword.
 *
 * @phpstan-import-type Found from VerseFinder
 */
class FakeVerseFinder implements VerseFinder
{
    private const TOPICS = [
        'armor' => [
            ['reference' => 'Ephesians 6:10–18', 'why' => 'Paul describes the whole armor of God.'],
            ['reference' => '2 Corinthians 10:3–5', 'why' => 'The weapons of our warfare are not fleshly.'],
        ],
        'love' => [
            ['reference' => '1 Corinthians 13:4–8', 'why' => 'What love is and what it does.'],
            ['reference' => '1 John 4:7–12', 'why' => 'God is love, so love one another.'],
        ],
        'shepherd' => [
            ['reference' => 'Psalm 23', 'why' => 'The Lord as shepherd.'],
            ['reference' => 'John 10:11–15', 'why' => 'Jesus, the good shepherd.'],
        ],
    ];

    /** @var list<Found|FindingFailed|Closure(string): Found> */
    private array $queue = [];

    /** @var list<string> */
    public array $calls = [];

    /**
     * @param  Found|FindingFailed|Closure(string): Found  $result
     */
    public function push(array|FindingFailed|Closure $result): static
    {
        $this->queue[] = $result;

        return $this;
    }

    public function find(string $request): array
    {
        $this->calls[] = $request;
        $next = array_shift($this->queue);

        if ($next instanceof FindingFailed) {
            throw $next;
        }

        if ($next instanceof Closure) {
            $next = $next($request);
        }

        return $next ?? self::byKeyword($request);
    }

    /**
     * @return Found
     */
    private static function byKeyword(string $request): array
    {
        foreach (self::TOPICS as $keyword => $passages) {
            if (str_contains(mb_strtolower($request), $keyword)) {
                return ['passages' => $passages, 'message' => ''];
            }
        }

        return ['passages' => [], 'message' => 'The fake finder only knows armor, love, and shepherd.'];
    }
}
