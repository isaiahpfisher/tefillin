<?php

namespace App\Services\Esv;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Crossway's ESV API (https://api.esv.org/docs/passage-text/).
 */
class HttpEsvClient implements EsvClient
{
    public function __construct(
        private string $apiKey,
        private string $baseUrl,
        private int $timeout,
    ) {}

    public function verses(string $book, int $chapter, int $from, int $to): array
    {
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
