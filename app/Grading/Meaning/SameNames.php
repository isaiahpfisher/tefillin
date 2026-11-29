<?php

namespace App\Grading\Meaning;

use App\Bible\Book;
use App\Grading\Token;

/**
 * Other names that mean the same as the ones in a text, such as "God" for "the
 * LORD" (§5.3). Saying one of them isn't a missing name.
 *
 * The meaning model can't be relied on to tell names apart: it scores "the
 * Lord our Father and God Jesus Christ" as the same as the two the other way
 * round. So this only accepts a name where it's clear who it means:
 *
 * - "LORD" and "GOD" in capitals stand for God's own name.
 * - A plain "Lord" is God in the Old Testament, where text copied from a
 *   website often loses its capitals. It isn't if there's a "LORD" too ("The
 *   LORD said unto my Lord"). Elsewhere it's often Jesus ("James the Lord's
 *   brother"), so nothing else is accepted.
 * - "The Lord" is accepted for "God" in the Old Testament, or if nothing else
 *   in the text is called Lord, Jesus, or Christ.
 * - Jesus and Christ are the same person, but "the Christ" is a title. "You
 *   are Jesus" doesn't mean "Thou art the Christ".
 *
 * A lowercase "lord" is never a name.
 */
final class SameNames
{
    private const GOD = ['god', 'jehovah', 'yahweh', 'almighty'];

    private const POSSESSIVES = ['my', 'your', 'his', 'her', 'our', 'their'];

    private const MESSIAH = ['messias', 'messiah'];

    /** @var list<list<string>>|null */
    private static ?array $groups = null;

    /** @var array<int, list<string>> Other words accepted for each target word, by its index. */
    private array $accepted = [];

    /** Whether the target calls God "the LORD". */
    private bool $lordIsGod = false;

    /** @var array<string, string> Names in the target, and those accepted for them, as the model should see them. */
    private array $spellings = [];

    /**
     * @param  list<Token>  $target  All of a unit's tokens.
     * @param  Book|null  $book  The book it's from, if it's scripture.
     */
    public function __construct(array $target, ?Book $book = null)
    {
        $words = array_map($this->word(...), $target);
        $isOld = $book?->isOldTestament() === true;
        $hasCapitalLord = false;
        $hasPlainLord = false;

        foreach ($target as $index => $token) {
            $hasCapitalLord = $hasCapitalLord || ($words[$index] === 'lord' && $this->isCapitals($token));
            $hasPlainLord = $hasPlainLord || ($words[$index] === 'lord' && $this->isPlainName($token));
        }

        $lordCanBeGod = $isOld || (! $hasPlainLord && array_intersect($words, ['jesus', 'christ']) === []);

        foreach ($target as $index => $token) {
            if (! $this->isCapitals($token) && ! $this->isPlainName($token)) {
                continue;
            }

            $word = $words[$index];
            $before = $words[$index - 1] ?? null;
            $next = $target[$index + 1] ?? null;
            $isGodsName = $this->isCapitals($token)
                || ($next !== null && $this->word($next) === 'god' && $this->isCapitals($next)) // "Lord GOD"
                || ($isOld && ! $hasCapitalLord);
            $this->lordIsGod = $this->lordIsGod || ($word === 'lord' && $isGodsName);

            $this->accepted[$index] = match (true) {
                $word === 'lord' => $isGodsName ? [...self::GOD, 'lord'] : [],
                in_array($word, self::GOD, true) => $lordCanBeGod || $this->isCapitals($token) ? [...self::GOD, 'lord'] : self::GOD,
                $word === 'christ' && $before === 'the', in_array($word, self::MESSIAH, true) => ['christ', ...self::MESSIAH],
                $word === 'jesus', $word === 'christ' => ['jesus', 'christ'],
                $word === 'ghost' && $before === 'holy' => ['spirit'],
                $word === 'spirit' && $before === 'holy' => ['ghost'],
                default => $this->groupOf($word),
            };
        }
    }

    /**
     * The other words accepted for a target word. Empty if it isn't a name, or
     * has no others.
     *
     * @param  int  $index  Its index in the unit.
     * @return list<string>
     */
    public function acceptedFor(int $index): array
    {
        return $this->accepted[$index] ?? [];
    }

    /**
     * Rewrite names the model may not know are the same, such as Cephas and
     * Peter. "The LORD your God" becomes "God", or saying only "God" would
     * leave something out. Used on the target and on what was said.
     *
     * @param  list<string>  $words  Modernized.
     * @return list<string>
     */
    public function rewrite(array $words): array
    {
        $rewritten = [];

        for ($i = 0; $i < count($words); $i++) {
            if ($this->lordIsGod && $words[$i] === 'lord' && in_array($words[$i + 1] ?? null, self::POSSESSIVES, true) && ($words[$i + 2] ?? null) === 'god') {
                if (end($rewritten) === 'the') {
                    array_pop($rewritten);
                }

                $rewritten[] = 'god';
                $i += 2;

                continue;
            }

            $rewritten[] = $this->spellings[$words[$i]] ?? $words[$i];
        }

        return $rewritten;
    }

    /**
     * Rewrite every name accepted for another as one word, to compare which
     * words were said.
     *
     * @param  list<string>  $words  Modernized.
     * @return list<string>
     */
    public function unify(array $words): array
    {
        $unified = [];

        foreach ($this->accepted as $accepted) {
            foreach ($accepted as $word) {
                $unified[$word] ??= $unified[$accepted[0]] ?? $accepted[0];
            }
        }

        return array_map(fn (string $word) => $unified[$word] ?? $word, $words);
    }

    /**
     * A word without its possessive: "lord" for "LORD's".
     */
    public static function word(Token $token): string
    {
        return preg_match('/[\'\x{2019}]s\W*$/u', $token->display) === 1 ? substr($token->word, 0, -1) : $token->word;
    }

    /**
     * @return list<string>
     */
    private function groupOf(string $word): array
    {
        foreach (self::groups() as $group) {
            if (in_array($word, $group, true)) {
                foreach ($group as $name) {
                    $this->spellings[$name] = $group[array_key_last($group)];
                }

                return $group;
            }
        }

        return [];
    }

    /** "LORD" or "LORD's", but not "Lord", "I", or "A". */
    private function isCapitals(Token $token): bool
    {
        return preg_match('/^\P{L}*\p{Lu}{2,}(?:[\'\x{2019}]s)?\P{L}*$/u', $token->display) === 1;
    }

    /** "Lord", but not "LORD" or "lord". */
    private function isPlainName(Token $token): bool
    {
        return preg_match('/^\P{L}*\p{Lu}\p{Ll}/u', $token->display) === 1;
    }

    /**
     * @return list<list<string>>
     */
    private static function groups(): array
    {
        // Not resource_path(): this also runs in plain unit tests.
        return self::$groups ??= require dirname(__DIR__, 3).'/resources/data/names.php';
    }
}
