<?php

namespace App\Recitation;

/**
 * Words used to bias Whisper toward names and archaic forms (§5.9).
 *
 * Only ever individual words, sorted so they can't spell out the passage: a
 * prompt holding the target could make Whisper "hear" correct text the user
 * didn't say (§12).
 */
final class Vocabulary
{
    private const MAX_WORDS = 40;

    private const ARCHAIC = [
        'thee', 'thou', 'thy', 'thine', 'ye', 'hath', 'hast', 'doth', 'dost', 'art', 'shalt', 'wilt', 'unto', 'wherefore', 'whosoever',
        'begat', 'behold', 'verily', 'yea', 'nay', 'lo', 'saith', 'sayeth', 'cometh', 'goeth', 'maketh', 'leadeth', 'restoreth', 'thereof', 'therein', 'whence', 'thither', 'hither', 'shew',
    ];

    /**
     * @param  list<string>  $texts
     * @return list<string>
     */
    public static function from(array $texts): array
    {
        $words = [];

        foreach ($texts as $text) {
            preg_match_all("/[\p{L}][\p{L}'’]*[.,;:!?]*/u", $text, $matches);
            $sentenceStart = true;

            foreach ($matches[0] as $match) {
                $word = rtrim($match, '.,;:!?');
                $isProperNoun = ! $sentenceStart && mb_strlen($word) > 2 && mb_strtoupper(mb_substr($word, 0, 1)) === mb_substr($word, 0, 1);

                if ($isProperNoun || in_array(mb_strtolower($word), self::ARCHAIC, true)) {
                    $words[$isProperNoun ? $word : mb_strtolower($word)] = true;
                }

                $sentenceStart = (bool) preg_match('/[.;:!?]$/', $match);
            }
        }

        $words = array_map('strval', array_keys($words));
        sort($words);

        return array_slice($words, 0, self::MAX_WORDS);
    }
}
