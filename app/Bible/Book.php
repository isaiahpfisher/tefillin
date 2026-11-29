<?php

namespace App\Bible;

/**
 * The 66 books of the Protestant canon in canonical order.
 *
 * Verse counts follow standard English (KJV) versification and were
 * generated from the KJV dataset in database/data. Do not edit by hand.
 */
enum Book: int
{
    case Genesis = 1;
    case Exodus = 2;
    case Leviticus = 3;
    case Numbers = 4;
    case Deuteronomy = 5;
    case Joshua = 6;
    case Judges = 7;
    case Ruth = 8;
    case FirstSamuel = 9;
    case SecondSamuel = 10;
    case FirstKings = 11;
    case SecondKings = 12;
    case FirstChronicles = 13;
    case SecondChronicles = 14;
    case Ezra = 15;
    case Nehemiah = 16;
    case Esther = 17;
    case Job = 18;
    case Psalms = 19;
    case Proverbs = 20;
    case Ecclesiastes = 21;
    case SongOfSolomon = 22;
    case Isaiah = 23;
    case Jeremiah = 24;
    case Lamentations = 25;
    case Ezekiel = 26;
    case Daniel = 27;
    case Hosea = 28;
    case Joel = 29;
    case Amos = 30;
    case Obadiah = 31;
    case Jonah = 32;
    case Micah = 33;
    case Nahum = 34;
    case Habakkuk = 35;
    case Zephaniah = 36;
    case Haggai = 37;
    case Zechariah = 38;
    case Malachi = 39;
    case Matthew = 40;
    case Mark = 41;
    case Luke = 42;
    case John = 43;
    case Acts = 44;
    case Romans = 45;
    case FirstCorinthians = 46;
    case SecondCorinthians = 47;
    case Galatians = 48;
    case Ephesians = 49;
    case Philippians = 50;
    case Colossians = 51;
    case FirstThessalonians = 52;
    case SecondThessalonians = 53;
    case FirstTimothy = 54;
    case SecondTimothy = 55;
    case Titus = 56;
    case Philemon = 57;
    case Hebrews = 58;
    case James = 59;
    case FirstPeter = 60;
    case SecondPeter = 61;
    case FirstJohn = 62;
    case SecondJohn = 63;
    case ThirdJohn = 64;
    case Jude = 65;
    case Revelation = 66;

    public function isOldTestament(): bool
    {
        return $this->value <= self::Malachi->value;
    }

    /**
     * Verses per chapter, keyed by book number.
     *
     * @var array<int, list<int>>
     */
    private const VERSES = [
        1 => [31, 25, 24, 26, 32, 22, 24, 22, 29, 32, 32, 20, 18, 24, 21, 16, 27, 33, 38, 18, 34, 24, 20, 67, 34, 35, 46, 22, 35, 43, 55, 32, 20, 31, 29, 43, 36, 30, 23, 23, 57, 38, 34, 34, 28, 34, 31, 22, 33, 26],
        2 => [22, 25, 22, 31, 23, 30, 25, 32, 35, 29, 10, 51, 22, 31, 27, 36, 16, 27, 25, 26, 36, 31, 33, 18, 40, 37, 21, 43, 46, 38, 18, 35, 23, 35, 35, 38, 29, 31, 43, 38],
        3 => [17, 16, 17, 35, 19, 30, 38, 36, 24, 20, 47, 8, 59, 57, 33, 34, 16, 30, 37, 27, 24, 33, 44, 23, 55, 46, 34],
        4 => [54, 34, 51, 49, 31, 27, 89, 26, 23, 36, 35, 16, 33, 45, 41, 50, 13, 32, 22, 29, 35, 41, 30, 25, 18, 65, 23, 31, 40, 16, 54, 42, 56, 29, 34, 13],
        5 => [46, 37, 29, 49, 33, 25, 26, 20, 29, 22, 32, 32, 18, 29, 23, 22, 20, 22, 21, 20, 23, 30, 25, 22, 19, 19, 26, 68, 29, 20, 30, 52, 29, 12],
        6 => [18, 24, 17, 24, 15, 27, 26, 35, 27, 43, 23, 24, 33, 15, 63, 10, 18, 28, 51, 9, 45, 34, 16, 33],
        7 => [36, 23, 31, 24, 31, 40, 25, 35, 57, 18, 40, 15, 25, 20, 20, 31, 13, 31, 30, 48, 25],
        8 => [22, 23, 18, 22],
        9 => [28, 36, 21, 22, 12, 21, 17, 22, 27, 27, 15, 25, 23, 52, 35, 23, 58, 30, 24, 42, 15, 23, 29, 22, 44, 25, 12, 25, 11, 31, 13],
        10 => [27, 32, 39, 12, 25, 23, 29, 18, 13, 19, 27, 31, 39, 33, 37, 23, 29, 33, 43, 26, 22, 51, 39, 25],
        11 => [53, 46, 28, 34, 18, 38, 51, 66, 28, 29, 43, 33, 34, 31, 34, 34, 24, 46, 21, 43, 29, 53],
        12 => [18, 25, 27, 44, 27, 33, 20, 29, 37, 36, 21, 21, 25, 29, 38, 20, 41, 37, 37, 21, 26, 20, 37, 20, 30],
        13 => [54, 55, 24, 43, 26, 81, 40, 40, 44, 14, 47, 40, 14, 17, 29, 43, 27, 17, 19, 8, 30, 19, 32, 31, 31, 32, 34, 21, 30],
        14 => [17, 18, 17, 22, 14, 42, 22, 18, 31, 19, 23, 16, 22, 15, 19, 14, 19, 34, 11, 37, 20, 12, 21, 27, 28, 23, 9, 27, 36, 27, 21, 33, 25, 33, 27, 23],
        15 => [11, 70, 13, 24, 17, 22, 28, 36, 15, 44],
        16 => [11, 20, 32, 23, 19, 19, 73, 18, 38, 39, 36, 47, 31],
        17 => [22, 23, 15, 17, 14, 14, 10, 17, 32, 3],
        18 => [22, 13, 26, 21, 27, 30, 21, 22, 35, 22, 20, 25, 28, 22, 35, 22, 16, 21, 29, 29, 34, 30, 17, 25, 6, 14, 23, 28, 25, 31, 40, 22, 33, 37, 16, 33, 24, 41, 30, 24, 34, 17],
        19 => [6, 12, 8, 8, 12, 10, 17, 9, 20, 18, 7, 8, 6, 7, 5, 11, 15, 50, 14, 9, 13, 31, 6, 10, 22, 12, 14, 9, 11, 12, 24, 11, 22, 22, 28, 12, 40, 22, 13, 17, 13, 11, 5, 26, 17, 11, 9, 14, 20, 23, 19, 9, 6, 7, 23, 13, 11, 11, 17, 12, 8, 12, 11, 10, 13, 20, 7, 35, 36, 5, 24, 20, 28, 23, 10, 12, 20, 72, 13, 19, 16, 8, 18, 12, 13, 17, 7, 18, 52, 17, 16, 15, 5, 23, 11, 13, 12, 9, 9, 5, 8, 28, 22, 35, 45, 48, 43, 13, 31, 7, 10, 10, 9, 8, 18, 19, 2, 29, 176, 7, 8, 9, 4, 8, 5, 6, 5, 6, 8, 8, 3, 18, 3, 3, 21, 26, 9, 8, 24, 13, 10, 7, 12, 15, 21, 10, 20, 14, 9, 6],
        20 => [33, 22, 35, 27, 23, 35, 27, 36, 18, 32, 31, 28, 25, 35, 33, 33, 28, 24, 29, 30, 31, 29, 35, 34, 28, 28, 27, 28, 27, 33, 31],
        21 => [18, 26, 22, 16, 20, 12, 29, 17, 18, 20, 10, 14],
        22 => [17, 17, 11, 16, 16, 13, 13, 14],
        23 => [31, 22, 26, 6, 30, 13, 25, 22, 21, 34, 16, 6, 22, 32, 9, 14, 14, 7, 25, 6, 17, 25, 18, 23, 12, 21, 13, 29, 24, 33, 9, 20, 24, 17, 10, 22, 38, 22, 8, 31, 29, 25, 28, 28, 25, 13, 15, 22, 26, 11, 23, 15, 12, 17, 13, 12, 21, 14, 21, 22, 11, 12, 19, 12, 25, 24],
        24 => [19, 37, 25, 31, 31, 30, 34, 22, 26, 25, 23, 17, 27, 22, 21, 21, 27, 23, 15, 18, 14, 30, 40, 10, 38, 24, 22, 17, 32, 24, 40, 44, 26, 22, 19, 32, 21, 28, 18, 16, 18, 22, 13, 30, 5, 28, 7, 47, 39, 46, 64, 34],
        25 => [22, 22, 66, 22, 22],
        26 => [28, 10, 27, 17, 17, 14, 27, 18, 11, 22, 25, 28, 23, 23, 8, 63, 24, 32, 14, 49, 32, 31, 49, 27, 17, 21, 36, 26, 21, 26, 18, 32, 33, 31, 15, 38, 28, 23, 29, 49, 26, 20, 27, 31, 25, 24, 23, 35],
        27 => [21, 49, 30, 37, 31, 28, 28, 27, 27, 21, 45, 13],
        28 => [11, 23, 5, 19, 15, 11, 16, 14, 17, 15, 12, 14, 16, 9],
        29 => [20, 32, 21],
        30 => [15, 16, 15, 13, 27, 14, 17, 14, 15],
        31 => [21],
        32 => [17, 10, 10, 11],
        33 => [16, 13, 12, 13, 15, 16, 20],
        34 => [15, 13, 19],
        35 => [17, 20, 19],
        36 => [18, 15, 20],
        37 => [15, 23],
        38 => [21, 13, 10, 14, 11, 15, 14, 23, 17, 12, 17, 14, 9, 21],
        39 => [14, 17, 18, 6],
        40 => [25, 23, 17, 25, 48, 34, 29, 34, 38, 42, 30, 50, 58, 36, 39, 28, 27, 35, 30, 34, 46, 46, 39, 51, 46, 75, 66, 20],
        41 => [45, 28, 35, 41, 43, 56, 37, 38, 50, 52, 33, 44, 37, 72, 47, 20],
        42 => [80, 52, 38, 44, 39, 49, 50, 56, 62, 42, 54, 59, 35, 35, 32, 31, 37, 43, 48, 47, 38, 71, 56, 53],
        43 => [51, 25, 36, 54, 47, 71, 53, 59, 41, 42, 57, 50, 38, 31, 27, 33, 26, 40, 42, 31, 25],
        44 => [26, 47, 26, 37, 42, 15, 60, 40, 43, 48, 30, 25, 52, 28, 41, 40, 34, 28, 41, 38, 40, 30, 35, 27, 27, 32, 44, 31],
        45 => [32, 29, 31, 25, 21, 23, 25, 39, 33, 21, 36, 21, 14, 23, 33, 27],
        46 => [31, 16, 23, 21, 13, 20, 40, 13, 27, 33, 34, 31, 13, 40, 58, 24],
        47 => [24, 17, 18, 18, 21, 18, 16, 24, 15, 18, 33, 21, 14],
        48 => [24, 21, 29, 31, 26, 18],
        49 => [23, 22, 21, 32, 33, 24],
        50 => [30, 30, 21, 23],
        51 => [29, 23, 25, 18],
        52 => [10, 20, 13, 18, 28],
        53 => [12, 17, 18],
        54 => [20, 15, 16, 16, 25, 21],
        55 => [18, 26, 17, 22],
        56 => [16, 15, 15],
        57 => [25],
        58 => [14, 18, 19, 16, 14, 20, 28, 13, 28, 39, 40, 29, 25],
        59 => [27, 26, 18, 17, 20],
        60 => [25, 25, 22, 19, 14],
        61 => [21, 22, 18],
        62 => [10, 29, 24, 21, 21],
        63 => [13],
        64 => [14],
        65 => [25],
        66 => [20, 29, 22, 11, 14, 17, 17, 13, 21, 11, 19, 17, 18, 20, 8, 21, 18, 24, 21, 15, 27, 21],
    ];

    public function label(): string
    {
        return match ($this) {
            self::Genesis => 'Genesis',
            self::Exodus => 'Exodus',
            self::Leviticus => 'Leviticus',
            self::Numbers => 'Numbers',
            self::Deuteronomy => 'Deuteronomy',
            self::Joshua => 'Joshua',
            self::Judges => 'Judges',
            self::Ruth => 'Ruth',
            self::FirstSamuel => '1 Samuel',
            self::SecondSamuel => '2 Samuel',
            self::FirstKings => '1 Kings',
            self::SecondKings => '2 Kings',
            self::FirstChronicles => '1 Chronicles',
            self::SecondChronicles => '2 Chronicles',
            self::Ezra => 'Ezra',
            self::Nehemiah => 'Nehemiah',
            self::Esther => 'Esther',
            self::Job => 'Job',
            self::Psalms => 'Psalms',
            self::Proverbs => 'Proverbs',
            self::Ecclesiastes => 'Ecclesiastes',
            self::SongOfSolomon => 'Song of Solomon',
            self::Isaiah => 'Isaiah',
            self::Jeremiah => 'Jeremiah',
            self::Lamentations => 'Lamentations',
            self::Ezekiel => 'Ezekiel',
            self::Daniel => 'Daniel',
            self::Hosea => 'Hosea',
            self::Joel => 'Joel',
            self::Amos => 'Amos',
            self::Obadiah => 'Obadiah',
            self::Jonah => 'Jonah',
            self::Micah => 'Micah',
            self::Nahum => 'Nahum',
            self::Habakkuk => 'Habakkuk',
            self::Zephaniah => 'Zephaniah',
            self::Haggai => 'Haggai',
            self::Zechariah => 'Zechariah',
            self::Malachi => 'Malachi',
            self::Matthew => 'Matthew',
            self::Mark => 'Mark',
            self::Luke => 'Luke',
            self::John => 'John',
            self::Acts => 'Acts',
            self::Romans => 'Romans',
            self::FirstCorinthians => '1 Corinthians',
            self::SecondCorinthians => '2 Corinthians',
            self::Galatians => 'Galatians',
            self::Ephesians => 'Ephesians',
            self::Philippians => 'Philippians',
            self::Colossians => 'Colossians',
            self::FirstThessalonians => '1 Thessalonians',
            self::SecondThessalonians => '2 Thessalonians',
            self::FirstTimothy => '1 Timothy',
            self::SecondTimothy => '2 Timothy',
            self::Titus => 'Titus',
            self::Philemon => 'Philemon',
            self::Hebrews => 'Hebrews',
            self::James => 'James',
            self::FirstPeter => '1 Peter',
            self::SecondPeter => '2 Peter',
            self::FirstJohn => '1 John',
            self::SecondJohn => '2 John',
            self::ThirdJohn => '3 John',
            self::Jude => 'Jude',
            self::Revelation => 'Revelation',
        };
    }

    /**
     * Common abbreviations accepted when parsing references.
     *
     * @return list<string>
     */
    public function abbreviations(): array
    {
        return match ($this) {
            self::Genesis => ['Gen', 'Ge', 'Gn'],
            self::Exodus => ['Exod', 'Exo', 'Ex'],
            self::Leviticus => ['Lev', 'Le', 'Lv'],
            self::Numbers => ['Num', 'Nu', 'Nm', 'Nb'],
            self::Deuteronomy => ['Deut', 'Dt', 'De'],
            self::Joshua => ['Josh', 'Jos', 'Jsh'],
            self::Judges => ['Judg', 'Jdg', 'Jg', 'Jdgs'],
            self::Ruth => ['Rth', 'Ru'],
            self::FirstSamuel => ['1 Sam', '1 Sa', '1 Sm'],
            self::SecondSamuel => ['2 Sam', '2 Sa', '2 Sm'],
            self::FirstKings => ['1 Kgs', '1 Ki', '1 Kin'],
            self::SecondKings => ['2 Kgs', '2 Ki', '2 Kin'],
            self::FirstChronicles => ['1 Chr', '1 Chron', '1 Ch'],
            self::SecondChronicles => ['2 Chr', '2 Chron', '2 Ch'],
            self::Ezra => ['Ezr'],
            self::Nehemiah => ['Neh', 'Ne'],
            self::Esther => ['Esth', 'Est', 'Es'],
            self::Job => ['Jb'],
            self::Psalms => ['Ps', 'Psa', 'Psalm', 'Pss', 'Psm'],
            self::Proverbs => ['Prov', 'Pro', 'Prv', 'Pr'],
            self::Ecclesiastes => ['Eccl', 'Ecc', 'Eccles', 'Qoh'],
            self::SongOfSolomon => ['Song', 'Song of Songs', 'SOS', 'Sg', 'Cant', 'Canticles'],
            self::Isaiah => ['Isa', 'Is'],
            self::Jeremiah => ['Jer', 'Je', 'Jr'],
            self::Lamentations => ['Lam', 'La'],
            self::Ezekiel => ['Ezek', 'Eze', 'Ezk'],
            self::Daniel => ['Dan', 'Da', 'Dn'],
            self::Hosea => ['Hos', 'Ho'],
            self::Joel => ['Jl'],
            self::Amos => ['Am'],
            self::Obadiah => ['Obad', 'Ob'],
            self::Jonah => ['Jon', 'Jnh'],
            self::Micah => ['Mic', 'Mc'],
            self::Nahum => ['Nah', 'Na'],
            self::Habakkuk => ['Hab', 'Hb'],
            self::Zephaniah => ['Zeph', 'Zep', 'Zp'],
            self::Haggai => ['Hag', 'Hg'],
            self::Zechariah => ['Zech', 'Zec', 'Zc'],
            self::Malachi => ['Mal', 'Ml'],
            self::Matthew => ['Matt', 'Mt', 'Mat'],
            self::Mark => ['Mk', 'Mrk', 'Mr'],
            self::Luke => ['Lk', 'Luk'],
            self::John => ['Jn', 'Jhn', 'Joh'],
            self::Acts => ['Ac'],
            self::Romans => ['Rom', 'Ro', 'Rm'],
            self::FirstCorinthians => ['1 Cor', '1 Co'],
            self::SecondCorinthians => ['2 Cor', '2 Co'],
            self::Galatians => ['Gal', 'Ga'],
            self::Ephesians => ['Eph', 'Ephes'],
            self::Philippians => ['Phil', 'Php', 'Pp'],
            self::Colossians => ['Col'],
            self::FirstThessalonians => ['1 Thess', '1 Thes', '1 Th'],
            self::SecondThessalonians => ['2 Thess', '2 Thes', '2 Th'],
            self::FirstTimothy => ['1 Tim', '1 Ti', '1 Tm'],
            self::SecondTimothy => ['2 Tim', '2 Ti', '2 Tm'],
            self::Titus => ['Tit'],
            self::Philemon => ['Philem', 'Phlm', 'Phm'],
            self::Hebrews => ['Heb'],
            self::James => ['Jas', 'Jm'],
            self::FirstPeter => ['1 Pet', '1 Pe', '1 Pt'],
            self::SecondPeter => ['2 Pet', '2 Pe', '2 Pt'],
            self::FirstJohn => ['1 Jn', '1 Jhn'],
            self::SecondJohn => ['2 Jn', '2 Jhn'],
            self::ThirdJohn => ['3 Jn', '3 Jhn'],
            self::Jude => ['Jud', 'Jd'],
            self::Revelation => ['Rev', 'Re', 'Rv', 'Revelations'],
        };
    }

    /**
     * The label to use with a chapter number ("Psalm 23", not "Psalms 23").
     */
    public function chapterLabel(): string
    {
        return $this === self::Psalms ? 'Psalm' : $this->label();
    }

    public function chapterCount(): int
    {
        return count(self::VERSES[$this->value]);
    }

    public function hasChapter(int $chapter): bool
    {
        return $chapter >= 1 && $chapter <= $this->chapterCount();
    }

    public function verseCount(int $chapter): int
    {
        return self::VERSES[$this->value][$chapter - 1]
            ?? throw new \OutOfRangeException("{$this->label()} has no chapter {$chapter}.");
    }

    public function totalVerses(): int
    {
        return array_sum(self::VERSES[$this->value]);
    }

    public function isSingleChapter(): bool
    {
        return $this->chapterCount() === 1;
    }

    /**
     * Find a book by name or abbreviation, e.g. "Rom", "1 Cor", "I Cor.",
     * "First Corinthians", "Song of Songs". Falls back to an unambiguous
     * prefix of the full name ("Deuter").
     */
    public static function find(string $name): ?self
    {
        $key = self::normalize($name);

        if ($key === '') {
            return null;
        }

        static $index = null;
        $index ??= self::buildIndex();

        if (isset($index[$key])) {
            return $index[$key];
        }

        if (strlen($key) < 3) {
            return null;
        }

        $matches = array_filter(
            self::cases(),
            fn (self $book) => str_starts_with(self::normalize($book->label()), $key),
        );

        return count($matches) === 1 ? array_values($matches)[0] : null;
    }

    /**
     * @return array<string, self>
     */
    private static function buildIndex(): array
    {
        $index = [];

        foreach (self::cases() as $book) {
            foreach ([$book->label(), ...$book->abbreviations()] as $name) {
                $index[self::normalize($name)] = $book;
            }
        }

        return $index;
    }

    /**
     * Lowercase, turn ordinal prefixes into digits, and drop spaces and dots:
     * "I Cor." → "1cor", "Second Kings" → "2kings".
     */
    private static function normalize(string $name): string
    {
        $name = strtolower(trim($name));
        $name = (string) preg_replace(
            ['/^(iii|3rd|third)[\s.]+/', '/^(ii|2nd|second)[\s.]+/', '/^(i|1st|first)[\s.]+/'],
            ['3', '2', '1'],
            $name,
        );

        return (string) preg_replace('/[\s.]+/', '', $name);
    }
}
