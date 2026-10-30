<?php

namespace App\Grading;

use App\Enums\Strictness;
use RuntimeException;

/**
 * Turns text into tokens so that differences that are always forgiven (§5.2)
 * disappear: capitalization, punctuation, number forms, and homophones. In
 * Standard mode contractions are also expanded so they match (§5.3).
 *
 * Grading never trusts the display text, only the keys.
 */
final class Normalizer
{
    private const UNITS = ['one' => 1, 'two' => 2, 'three' => 3, 'four' => 4, 'five' => 5, 'six' => 6, 'seven' => 7, 'eight' => 8, 'nine' => 9];

    private const TEENS = ['ten' => 10, 'eleven' => 11, 'twelve' => 12, 'thirteen' => 13, 'fourteen' => 14, 'fifteen' => 15, 'sixteen' => 16, 'seventeen' => 17, 'eighteen' => 18, 'nineteen' => 19];

    private const TENS = ['twenty' => 20, 'thirty' => 30, 'forty' => 40, 'fifty' => 50, 'sixty' => 60, 'seventy' => 70, 'eighty' => 80, 'ninety' => 90];

    private const SCALES = ['thousand' => 1000, 'million' => 1000000];

    private const ORDINALS = [
        1 => 'first', 2 => 'second', 3 => 'third', 4 => 'fourth', 5 => 'fifth', 6 => 'sixth', 7 => 'seventh', 8 => 'eighth', 9 => 'ninth', 10 => 'tenth',
        11 => 'eleventh', 12 => 'twelfth', 13 => 'thirteenth', 14 => 'fourteenth', 15 => 'fifteenth', 16 => 'sixteenth', 17 => 'seventeenth', 18 => 'eighteenth', 19 => 'nineteenth', 20 => 'twentieth',
    ];

    private const CONTRACTIONS = [
        "don't" => ['do', 'not'], "doesn't" => ['does', 'not'], "didn't" => ['did', 'not'],
        "isn't" => ['is', 'not'], "aren't" => ['are', 'not'], "wasn't" => ['was', 'not'], "weren't" => ['were', 'not'],
        "haven't" => ['have', 'not'], "hasn't" => ['has', 'not'], "hadn't" => ['had', 'not'],
        "won't" => ['will', 'not'], "wouldn't" => ['would', 'not'], "shouldn't" => ['should', 'not'], "couldn't" => ['could', 'not'],
        "can't" => ['can', 'not'], 'cannot' => ['can', 'not'],
        "i'm" => ['i', 'am'], "you're" => ['you', 'are'], "we're" => ['we', 'are'], "they're" => ['they', 'are'],
        "he's" => ['he', 'is'], "she's" => ['she', 'is'], "it's" => ['it', 'is'], "that's" => ['that', 'is'], "there's" => ['there', 'is'], "what's" => ['what', 'is'], "who's" => ['who', 'is'],
        "i've" => ['i', 'have'], "you've" => ['you', 'have'], "we've" => ['we', 'have'], "they've" => ['they', 'have'],
        "i'll" => ['i', 'will'], "you'll" => ['you', 'will'], "he'll" => ['he', 'will'], "she'll" => ['she', 'will'], "we'll" => ['we', 'will'], "they'll" => ['they', 'will'], "it'll" => ['it', 'will'],
        "let's" => ['let', 'us'],
    ];

    /** @var array<string, string>|null */
    private static ?array $homophones = null;

    /**
     * @return list<Token>
     */
    public function tokens(string $text, Strictness $strictness): array
    {
        $raw = $this->rawWords($text);
        $tokens = [];

        for ($i = 0; $i < count($raw); $i++) {
            $number = $this->numberAt($raw, $i);

            if ($number !== null) {
                [$value, $consumed] = $number;
                $display = implode(' ', array_column(array_slice($raw, $i, $consumed), 'display'));
                $key = self::numberKey($value);
                $tokens[] = new Token($display, $key, self::canonical($key), isNumber: true);
                $i += $consumed - 1;

                continue;
            }

            ['display' => $display, 'lower' => $lower] = $raw[$i];

            if ($strictness === Strictness::Standard && isset(self::CONTRACTIONS[$lower])) {
                [$first, $second] = self::CONTRACTIONS[$lower];
                $tokens[] = new Token($display, $first, self::canonical($first));
                $tokens[] = new Token('', $second, self::canonical($second));

                continue;
            }

            $word = str_replace("'", '', $this->spelledOrdinal($lower));
            $tokens[] = new Token($display, $word, self::canonical($word));
        }

        return $tokens;
    }

    /**
     * Split into words, keeping each word's attached punctuation for display.
     *
     * @return list<array{display: string, lower: string}>
     */
    private function rawWords(string $text): array
    {
        $text = str_replace(['’', '‘', 'ʼ'], "'", $text);
        $text = (string) preg_replace('/(?<=\d),(?=\d{3}\b)/', '', $text); // "144,000"

        $words = [];

        foreach (preg_split('/\s+/u', trim($text), flags: PREG_SPLIT_NO_EMPTY) ?: [] as $chunk) {
            preg_match_all("/[\p{L}\p{N}]+(?:'[\p{L}\p{N}]+)*/u", $chunk, $matches);
            $parts = $matches[0];

            foreach ($parts as $part) {
                $words[] = [
                    'display' => count($parts) === 1 ? $chunk : $part,
                    'lower' => mb_strtolower($part),
                ];
            }
        }

        return $words;
    }

    /**
     * Parse a number starting at $i, in digits or in words, including archaic
     * forms: "144000", "an hundred and forty", "four and twenty".
     *
     * @param  list<array{display: string, lower: string}>  $raw
     * @return array{int, int}|null The value and how many raw words it spans.
     */
    private function numberAt(array $raw, int $i): ?array
    {
        $first = $raw[$i]['lower'];

        if (preg_match('/^\d{1,9}$/', $first)) {
            return [(int) $first, 1];
        }

        $total = 0;
        $current = 0;
        $last = null;
        $j = $i;

        // "a hundred", "an hundred", "a thousand".
        if (in_array($first, ['a', 'an'], true)) {
            $next = $raw[$i + 1]['lower'] ?? null;

            if ($next !== 'hundred' && ! isset(self::SCALES[$next])) {
                return null;
            }

            $current = 1;
            $last = 'article';
            $j++;
        }

        while (isset($raw[$j])) {
            $word = $raw[$j]['lower'];
            $joined = 0;

            if ($word === 'and') {
                $next = $raw[$j + 1]['lower'] ?? '';

                if (! $this->andJoins($last, $current, $next)) {
                    break;
                }

                $word = $next;
                $joined = 1;
            }

            $kind = self::numberKind($word);

            if ($kind === null || ! $this->follows($last, $kind, $joined === 1)) {
                break;
            }

            match ($kind) {
                'unit' => $current += self::UNITS[$word],
                'teen' => $current += self::TEENS[$word],
                'tens' => $current += self::TENS[$word],
                'hundred' => $current = max($current, 1) * 100,
                'scale' => [$total, $current] = [$total + max($current, 1) * self::SCALES[$word], 0],
            };

            $last = $kind;
            $j += 1 + $joined;
        }

        return $last === null || $last === 'article' ? null : [$total + $current, $j - $i];
    }

    /**
     * Only join across "and" where it's number grammar, so "two and three"
     * stays two numbers while "forty and four" and "four and twenty" don't.
     */
    private function andJoins(?string $last, int $current, string $next): bool
    {
        $kind = self::numberKind($next);

        return match ($last) {
            'hundred', 'scale' => $kind !== null,
            'tens' => $kind === 'unit',
            'unit' => $kind === 'tens' && $current < 10,
            default => false,
        };
    }

    private function follows(?string $last, string $kind, bool $joined): bool
    {
        return match ($kind) {
            'unit' => in_array($last, [null, 'tens', 'hundred', 'scale'], true),
            'teen' => in_array($last, [null, 'hundred', 'scale'], true),
            'tens' => in_array($last, [null, 'hundred', 'scale'], true) || ($joined && $last === 'unit'),
            'hundred' => in_array($last, [null, 'article', 'unit', 'teen'], true),
            'scale' => in_array($last, [null, 'article', 'unit', 'teen', 'tens', 'hundred'], true),
            default => false,
        };
    }

    /**
     * @return 'unit'|'teen'|'tens'|'hundred'|'scale'|null
     */
    private static function numberKind(string $word): ?string
    {
        return match (true) {
            isset(self::UNITS[$word]) => 'unit',
            isset(self::TEENS[$word]) => 'teen',
            isset(self::TENS[$word]) => 'tens',
            $word === 'hundred' => 'hundred',
            isset(self::SCALES[$word]) => 'scale',
            default => null,
        };
    }

    /**
     * Single-word numbers keep their word as the key so number homophones
     * ("two"/"to", "four"/"for") still match. Others use the value.
     */
    private static function numberKey(int $value): string
    {
        $name = array_search($value, self::UNITS + self::TEENS + self::TENS, true);

        return is_string($name) ? $name : ($value === 0 ? 'zero' : "#{$value}");
    }

    private function spelledOrdinal(string $word): string
    {
        if (preg_match('/^(\d+)(?:st|nd|rd|th)$/', $word, $m)) {
            return self::ORDINALS[(int) $m[1]] ?? $word;
        }

        return $word;
    }

    private static function canonical(string $word): string
    {
        self::$homophones ??= self::loadHomophones();

        return self::$homophones[$word] ?? $word;
    }

    /**
     * @return array<string, string> Word => its group's first word.
     */
    private static function loadHomophones(): array
    {
        $path = dirname(__DIR__, 2).'/resources/data/homophones.php';
        $groups = require $path;

        if (! is_array($groups)) {
            throw new RuntimeException("Invalid homophone list at {$path}.");
        }

        $map = [];

        foreach ($groups as $group) {
            foreach ($group as $word) {
                $map[$word] = $group[0];
            }
        }

        return $map;
    }
}
