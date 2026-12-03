<?php

namespace App\Services\Esv;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Crossway's ESV API (https://api.esv.org/docs/passage-text/).
 *
 * Crossway allows 5,000 requests a day, 1,000 an hour, and 60 a minute for
 * the whole app. Past any of them, requests fail here instead of being sent.
 */
class HttpEsvClient implements EsvClient
{
    /** @var array<string, array{int, int}> Name => [requests, seconds]. */
    public const RATE_LIMITS = [
        'minute' => [60, 60],
        'hour' => [1000, 3600],
        'day' => [5000, 86400],
    ];

    public function __construct(
        private string $apiKey,
        private string $baseUrl,
        private int $timeout,
    ) {}

    public function verses(string $book, int $chapter, int $from, int $to): array
    {
        $this->countRequest();

        try {
            $response = Http::withHeaders(['Authorization' => "Token {$this->apiKey}"])
                ->timeout($this->timeout)
                ->get(rtrim($this->baseUrl, '/').'/passage/text/', [
                    'q' => "{$book} {$chapter}:{$from}-{$to}",
                    'include-passage-references' => 'false',
                    'include-verse-numbers' => 'true',
                    'include-first-verse-numbers' => 'true',
                    'include-footnotes' => 'false',
                    'include-footnote-body' => 'false',
                    'include-headings' => 'false',
                    'include-short-copyright' => 'false',
                    'include-copyright' => 'false',
                    'include-selahs' => 'false',
                    'indent-poetry' => 'false',
                    'indent-paragraphs' => '0',
                ]);
        } catch (ConnectionException $e) {
            throw new EsvRequestFailed('Could not reach the ESV API.', previous: $e);
        }

        if ($response->status() === 429) {
            throw new EsvRequestFailed('The ESV API is limiting requests. Try again in a minute.');
        }

        if ($response->failed()) {
            throw new EsvRequestFailed("ESV API returned HTTP {$response->status()}.");
        }

        $passage = $response->json('passages.0');

        if (! is_string($passage)) {
            throw new EsvRequestFailed("ESV API returned no text for {$book} {$chapter}:{$from}-{$to}.");
        }

        return $this->splitVerses($passage, $from, $to);
    }

    /**
     * @throws EsvRequestFailed
     */
    private function countRequest(): void
    {
        foreach (self::RATE_LIMITS as $name => [$requests]) {
            if (RateLimiter::tooManyAttempts("esv-api:{$name}", $requests)) {
                throw new EsvRequestFailed("The ESV API's limit for this {$name} has been reached. Try again later.");
            }
        }

        foreach (self::RATE_LIMITS as $name => [, $seconds]) {
            RateLimiter::hit("esv-api:{$name}", $seconds);
        }
    }

    /**
     * Split "[28] And we know… [29] For those…" into verse number => text.
     *
     * @return array<int, string>
     */
    private function splitVerses(string $passage, int $from, int $to): array
    {
        $parts = preg_split('/\[(\d+)\]/', $passage, flags: PREG_SPLIT_DELIM_CAPTURE) ?: [];
        $verses = [];

        for ($i = 1; $i + 1 < count($parts); $i += 2) {
            $number = (int) $parts[$i];
            $text = trim((string) preg_replace('/\s+/', ' ', $parts[$i + 1]));

            if ($number >= $from && $number <= $to && $text !== '') {
                $verses[$number] = $text;
            }
        }

        return $verses;
    }
}
