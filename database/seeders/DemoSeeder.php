<?php

namespace Database\Seeders;

use App\Enums\Strictness;
use App\Grading\Meaning\FakeSimilarityScorer;
use App\Grading\Meaning\SemanticVerseChecker;
use App\Library\AddScripture;
use App\Library\CollectionItems;
use App\Library\CreateDocument;
use App\Library\LibraryItems;
use App\Library\UnitText;
use App\Models\Document;
use App\Models\Passage;
use App\Models\RecitationSession;
use App\Models\ReviewState;
use App\Models\Translation;
use App\Models\Unit;
use App\Models\User;
use App\Recitation\RecitationEngine;
use App\Recitation\StartRecitation;
use App\Services\Transcription\FakeTranscriber;
use App\Support\PracticeDay;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Http\File;
use Illuminate\Support\Facades\DB;
use LogicException;
use RuntimeException;

/**
 * An account with six months of believable history, for demos. It's part of
 * `php artisan migrate:fresh --seed`, which erases the whole database first.
 * To add or reset only the demo account:
 *
 *     php artisan db:seed --class=DemoSeeder
 *
 * Every recitation goes through the app's own grading and scheduling, so the
 * marks, scores, and trouble words are real results. Dates count back from
 * today, and nothing is random, so it tells the same story each time. It
 * never calls a real transcription or meaning service.
 *
 * Running it again resets the demo account, and only that account. It stops
 * if an account with the demo email has another name, as someone else made it.
 */
class DemoSeeder extends Seeder
{
    public const EMAIL = 'demo@tefillin.test';

    /** Also how the seeder knows an account is its own, and safe to replace. */
    public const NAME = 'Grace Miller (demo)';

    public const PASSWORD = 'password';

    /** Psalm 121 is practiced on each of these days, and something else today. */
    private const STREAK_BEFORE_TODAY = 15;

    private const FIRST_DAY = 170;

    private const WORDS_PER_SECOND = 2.2;

    private User $user;

    private Translation $kjv;

    private FakeTranscriber $transcriber;

    private RecitationEngine $engine;

    /** @var list<array{item: Unit|Passage, daysAgo: int, swaps: array<string, string>, words: int|null, skip: int|null, hintAfter: string|null}> */
    private array $takes = [];

    /** @var array<string, int> Days until each item is next due, by key(). */
    private array $dueIn = [];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('The demo account has a public password, so it can’t be created in production.');
        }

        // Before anything else, so nothing has been changed yet.
        if (User::where('email', self::EMAIL)->where('name', '!=', self::NAME)->exists()) {
            throw new RuntimeException('An account already uses '.self::EMAIL.', but this seeder didn’t make it. Nothing was changed.');
        }

        if (! Translation::where('code', 'KJV')->whereHas('verses')->exists()) {
            $this->call(TranslationSeeder::class);
        }

        $this->kjv = Translation::where('code', 'KJV')->firstOrFail();
        $this->transcriber = new FakeTranscriber;
        $this->engine = app()->makeWith(RecitationEngine::class, [
            'transcriber' => $this->transcriber,
            'meaning' => new SemanticVerseChecker(new FakeSimilarityScorer),
        ]);

        // All or nothing, so a failure can't leave half a demo.
        $example = DB::transaction(function (): RecitationSession {
            $this->user = $this->freshUser();
            $this->planLibrary();

            $example = $this->recordTakes();
            $this->setDueDates();

            return $example;
        });

        $this->command?->newLine();
        $this->command?->info('The demo account is ready.');
        $this->command?->table([], [
            ['Log in', route('login')],
            ['Email', self::EMAIL],
            ['Password', self::PASSWORD],
            ['Example results', route('recitations.show', $example)],
        ]);
        $this->command?->line('Open the example results after logging in. They show the marks even if your microphone or connection fails.');
        $this->command?->line('They expire after a day, so run this again before each demo.');
    }

    /**
     * Keeps the same id, so a browser that's already logged in stays that way.
     */
    private function freshUser(): User
    {
        $old = User::where('email', self::EMAIL)->where('name', self::NAME)->first();

        $id = $old?->id;
        $old?->delete();

        // Use the presenter's time zone, from their own account, so "today"
        // in the demo is their today.
        $timezone = User::where('timezone', '!=', 'UTC')->latest('id')->value('timezone');

        $user = (new User)->forceFill([
            ...($id === null ? [] : ['id' => $id]),
            'name' => self::NAME,
            'email' => self::EMAIL,
            'password' => self::PASSWORD,
            'timezone' => is_string($timezone) ? $timezone : 'America/Chicago',
            'strictness' => Strictness::Standard,
            'threshold' => 95,
            'default_translation_id' => $this->kjv->id,
            'created_at' => now()->subDays(self::FIRST_DAY),
        ]);
        $user->save();

        return $user->refresh();
    }

    private function planLibrary(): void
    {
        // Due today: a well-known psalm that was hard won. Reciting it whole
        // also reviews its three due verses.
        $psalm23 = $this->passage('Ps 23');
        $modern = ['maketh' => 'makes', 'leadeth' => 'leads', 'restoreth' => 'restores', 'preparest' => 'prepare', 'anointest' => 'anoint', 'runneth' => 'runs'];
        $this->take($psalm23, 150, words: 45);
        $this->take($psalm23, 147, $modern);
        $this->take($psalm23, 144, ['leadeth' => 'leads', 'restoreth' => 'restores', 'preparest' => 'prepare', 'runneth' => 'runs']);
        $this->take($psalm23, 138, ['leadeth' => 'leads', 'anointest' => 'anoint', 'runneth' => 'runs']);
        $this->take($psalm23, 127, ['leadeth' => 'leads', 'runneth' => 'runs']);
        $this->take($psalm23, 108, ['leadeth' => 'leads']);
        $this->take($psalm23, 80, ['preparest' => 'prepare']);
        $this->take($psalm23, 45);
        $this->take($psalm23, 24);
        $this->due(0, $psalm23, ...$psalm23->units->take(3));
        $this->due(5, ...$psalm23->units->slice(3));

        // Due today: the same word wrong again and again, for trouble words.
        $john = $this->verse('John 3:16');
        $eternal = ['everlasting' => 'eternal'];
        $this->take($john, 120, [...$eternal, 'only begotten Son' => 'only Son', 'believeth' => 'believes']);
        $this->take($john, 117, [...$eternal, 'believeth' => 'believes']);
        $this->take($john, 110, $eternal);
        $this->take($john, 95, $eternal);
        $this->take($john, 60);
        $this->take($john, 33, $eternal);
        $this->take($john, 8);
        $this->due(0, $john);

        // Due today: short enough to recite live. It starts and ends with the
        // same word, which used to end a recitation too soon.
        $rejoice = $this->verse('Phil 4:4');
        $this->take($rejoice, 40, ['alway' => 'always']);
        $this->take($rejoice, 37);
        $this->take($rejoice, 5);
        $this->due(0, $rejoice);

        // Being learned now, a little better every day.
        $psalm121 = $this->passage('Ps 121');
        $this->planPsalm121($psalm121);
        $this->due(2, $psalm121, ...$psalm121->units);

        // Recited today: every kind of mistake on one results page, between
        // verses that were perfect.
        $love = $this->passage('1 Cor 13:4-8');
        $this->take(
            $love,
            0,
            [
                'long, and is kind' => 'long, is kind',
                'easily ' => '',
                'Charity never faileth' => 'Love never faileth',
                'whether there be tongues, they shall cease; ' => '',
                'it shall vanish' => 'it shall surely one day vanish',
            ],
            skip: 3,
            hintAfter: 'Doth not behave itself',
        );

        // Meaning mode: own words that pass, and a dropped "not" that doesn't.
        $peace = $this->passage('Phil 4:6-7');
        $this->take($peace, 14, [
            'Be careful for nothing' => 'Do not be anxious about anything',
            'made known unto God' => 'known to God',
            'passeth' => 'surpasses',
            'shall keep' => 'will guard',
            'through Christ' => 'in Christ',
        ]);
        $this->take($peace, 4);
        $this->due(4, $peace, ...$peace->units);

        $eagles = $this->verse('Isa 40:31');
        $this->take($eagles, 7, ['and not be weary' => 'and be weary']);
        $this->take($eagles, 6);
        $this->take($eagles, 2);
        $this->due(3, $eagles);

        $romans = $this->passage('Rom 8:28-30');
        $this->planHabit([
            [$romans, ['Moreover whom' => 'And those whom']],
            [$this->passage('Prov 3:5-6'), ['thine heart' => 'your heart']],
            [$this->verse('Josh 1:9'), ['whithersoever' => 'wherever']],
            [$this->passage('Eph 2:8-9'), ['lest any man' => 'so no man']],
            [$this->verse('Heb 11:1'), ['evidence' => 'proof']],
            [$this->passage('Gal 5:22-23'), ['temperance' => 'patience']],
        ]);

        // Added, but not recited yet.
        $this->passage('Matt 5:3-12');

        app(LibraryItems::class)->archive($this->passage('1 Thess 5:16-18'));

        $catechism = $this->planCatechism();
        $this->planCreed();
        $this->addEsvTexts();

        $this->collection('Comfort', Strictness::Standard, 85, [$psalm23, $psalm121, $romans]);
        $this->collection('In my own words', Strictness::Meaning, 90, [$peace, $eagles]);
        $this->collection('Word for word', Strictness::Verbatim, 95, [$catechism]);
    }

    private function planPsalm121(Passage $passage): void
    {
        $swaps = [
            'unto the hills' => 'to the hills',
            'cometh' => 'comes',
            'suffer' => 'allow',
            'keepeth' => 'keeps',
            'neither slumber' => 'never slumber',
            'shade' => 'shadow',
            'smite' => 'strike',
            'preserve' => 'keep',
            'evermore' => 'ever',
        ];

        // How far they got, then how many of those words were still wrong.
        $words = [22, 34, 46, 58, 70, 85];
        $wrong = [9, 9, 8, 7, 6, 5, 4, 3, 3, 2, 2, 1, 1, 1, 0];

        for ($day = 0; $day < self::STREAK_BEFORE_TODAY; $day++) {
            $this->take(
                $passage,
                self::STREAK_BEFORE_TODAY - $day,
                array_slice($swaps, 0, $wrong[$day]),
                words: $words[$day] ?? null,
            );
        }
    }

    /**
     * Regular practice of verses that are now memorized. It stops the day
     * before the streak starts, so the streak is always the same length.
     *
     * @param  list<array{Unit|Passage, array<string, string>}>  $items  Each with a mistake that's made now and then.
     */
    private function planHabit(array $items): void
    {
        $turn = 0;

        for ($daysAgo = self::FIRST_DAY; $daysAgo > self::STREAK_BEFORE_TODAY + 1; $daysAgo--) {
            // Days off, then a steadier habit and more each day over time.
            $steady = $daysAgo < 90;
            $dayOff = $steady ? $daysAgo % 6 === 0 : in_array($daysAgo % 7, [0, 2, 3, 5], true);

            if ($dayOff) {
                continue;
            }

            $count = $steady ? 1 + $daysAgo % 3 : 1;

            for ($i = 0; $i < $count; $i++) {
                [$item, $mistake] = $items[$turn % count($items)];

                $this->take($item, $daysAgo, $turn % 5 === 0 ? $mistake : []);
                $turn++;
            }
        }
    }

    private function planCatechism(): Document
    {
        $document = $this->document('Westminster Shorter Catechism', [
            'Questions 1–3' => [
                'What is the chief end of man?' => 'Man’s chief end is to glorify God, and to enjoy him forever.',
                'What rule hath God given to direct us how we may glorify and enjoy him?' => 'The Word of God, which is contained in the Scriptures of the Old and New Testaments, is the only rule to direct us how we may glorify and enjoy him.',
                'What do the Scriptures principally teach?' => 'The Scriptures principally teach what man is to believe concerning God, and what duty God requires of man.',
            ],
            'Questions 4–6' => [
                'What is God?' => 'God is a Spirit, infinite, eternal, and unchangeable, in his being, wisdom, power, holiness, justice, goodness, and truth.',
                'Are there more Gods than one?' => 'There is but one only, the living and true God.',
                'How many persons are there in the Godhead?' => 'There are three persons in the Godhead; the Father, the Son, and the Holy Ghost; and these three are one God, the same in substance, equal in power and glory.',
            ],
        ]);

        [$end, $rule, $teach, $god] = $document->units()->get()->all();

        // Due today: three questions, answered one card at a time.
        $this->take($end, 62, ['enjoy him forever' => 'love him forever']);
        $this->take($end, 59);
        $this->take($end, 48);
        $this->take($end, 23);
        $this->due(0, $end, $rule, $teach);

        $this->take($rule, 57, ['contained' => 'found', 'only rule' => 'rule']);
        $this->take($rule, 55);
        $this->take($rule, 3);
        $this->take($teach, 52, ['principally' => 'mainly']);
        $this->take($teach, 50);
        $this->take($teach, 6);
        $this->take($god, 12, ['unchangeable' => 'unchanging', 'holiness, justice' => 'justice, holiness']);
        $this->take($god, 11, ['unchangeable' => 'unchanging']);
        $this->take($god, 10);

        return $document;
    }

    private function planCreed(): void
    {
        $document = $this->document('The Apostles’ Creed', [
            '' => [
                'I believe in God the Father Almighty, Maker of heaven and earth.',
                'And in Jesus Christ his only Son our Lord; who was conceived by the Holy Ghost, born of the Virgin Mary, suffered under Pontius Pilate, was crucified, dead, and buried; he descended into hell; the third day he rose again from the dead; he ascended into heaven, and sitteth on the right hand of God the Father Almighty; from thence he shall come to judge the quick and the dead.',
                'I believe in the Holy Ghost; the holy catholic Church; the communion of saints; the forgiveness of sins; the resurrection of the body; and the life everlasting. Amen.',
            ],
        ]);
        $creed = Passage::whereIn('section_id', $document->sections()->select('id'))->firstOrFail();

        $this->take($creed, 92, ['Maker' => 'Creator', 'sitteth on' => 'sits at', 'quick' => 'living', 'from thence' => 'from there']);
        $this->take($creed, 89, ['sitteth on' => 'sits at', 'quick' => 'living']);
        $this->take($creed, 76, ['quick' => 'living']);
        $this->take($creed, 31);
    }

    /**
     * ESV chapters as custom texts, not recited yet. This works while the ESV
     * option is off. "ESV" in their titles shows Crossway's notice (§4.3).
     */
    private function addEsvTexts(): void
    {
        /** @var array{texts: array<string, array<string, string>>} $data */
        $data = json_decode((string) file_get_contents(database_path('data/demo-esv.json')), true, flags: JSON_THROW_ON_ERROR);

        foreach ($data['texts'] as $title => $verses) {
            $this->document($title, ['' => $verses]);
        }
    }

    /**
     * Plan a recitation. They're recorded later, oldest first, as history and
     * schedules depend on the order.
     *
     * @param  array<string, string>  $swaps  What was said in place of what's written.
     * @param  int|null  $words  How many words were said before stopping.
     * @param  int|null  $skip  Which verse was skipped, from 1.
     * @param  string|null  $hintAfter  What had been said when a hint was used.
     */
    private function take(Unit|Passage $item, int $daysAgo, array $swaps = [], ?int $words = null, ?int $skip = null, ?string $hintAfter = null): void
    {
        $this->takes[] = compact('item', 'daysAgo', 'swaps', 'words', 'skip', 'hintAfter');
    }

    private function due(int $days, Unit|Passage ...$items): void
    {
        foreach ($items as $item) {
            $this->dueIn[$this->key($item->getMorphClass(), $item->id)] = $days;
        }
    }

    /**
     * @return RecitationSession Today's recitation, kept so its results can be opened.
     */
    private function recordTakes(): RecitationSession
    {
        // Sorting is stable, so recitations on one day keep their order.
        usort($this->takes, fn (array $a, array $b) => $b['daysAgo'] <=> $a['daysAgo']);

        $now = CarbonImmutable::now();
        $today = $this->user->today();
        $example = null;

        foreach ($this->takes as $index => $take) {
            // Evenings, a little apart. Today's is now, so it's never in the future.
            $at = $take['daysAgo'] === 0 ? $now : $this->daysFrom($today, -$take['daysAgo'])->start->addHours(14)->addMinutes($index % 60);

            $session = CarbonImmutable::withTestNow($at, fn () => $this->recite($take));

            if ($take['daysAgo'] === 0) {
                $example = $session;
            } else {
                $session->delete();
            }
        }

        return $example ?? throw new LogicException('The demo needs a recitation today.');
    }

    /**
     * @param  array{item: Unit|Passage, daysAgo: int, swaps: array<string, string>, words: int|null, skip: int|null, hintAfter: string|null}  $take
     */
    private function recite(array $take): RecitationSession
    {
        $item = $take['item'];
        $session = app(StartRecitation::class)(
            $this->user,
            $item instanceof Passage ? $item->id : null,
            $item instanceof Unit ? [$item->id] : [],
            null,
        )->refresh();

        $said = $this->said($take, $session);

        if ($take['hintAfter'] !== null) {
            $this->engine->live($session, $this->upTo($said, $take['hintAfter']));
            $this->engine->hint($session, null);
        }

        $this->transcriber->push($said, round(str_word_count($said) / self::WORDS_PER_SECOND, 1));

        // The fake transcriber never reads the file.
        return $this->engine->finish($session, new File(__FILE__));
    }

    /**
     * @param  array{item: Unit|Passage, daysAgo: int, swaps: array<string, string>, words: int|null, skip: int|null, hintAfter: string|null}  $take
     */
    private function said(array $take, RecitationSession $session): string
    {
        $units = $session->units();
        $texts = app(UnitText::class)->forUnits($units);
        $lines = array_map(fn (Unit $unit) => $texts[$unit->id], $units);
        $written = implode(' ', $lines);

        // A typo here would quietly remove a mistake the demo relies on.
        foreach (array_keys($take['swaps']) as $text) {
            if (! str_contains($written, $text)) {
                throw new LogicException("“{$text}” isn’t in “{$written}”");
            }
        }

        if ($take['skip'] !== null) {
            unset($lines[$take['skip'] - 1]);
        }

        $said = strtr(implode(' ', $lines), $take['swaps']);

        return $take['words'] === null
            ? $said
            : implode(' ', array_slice(explode(' ', $said), 0, $take['words']));
    }

    private function upTo(string $said, string $phrase): string
    {
        $position = strpos($said, $phrase);

        if ($position === false) {
            throw new LogicException("“{$phrase}” wasn’t said.");
        }

        return substr($said, 0, $position + strlen($phrase));
    }

    /**
     * Choose what's due today and in the days ahead, so the demo always opens
     * on the same list. Each schedule is changed as a whole, so it still makes
     * sense the next time the item is recited. Anything else that would be
     * overdue is spread over the next week.
     */
    private function setDueDates(): void
    {
        $today = $this->user->today();
        $spread = 0;

        foreach (ReviewState::where('user_id', $this->user->id)->orderBy('id')->get() as $state) {
            $days = $this->dueIn[$this->key($state->reviewable_type, $state->reviewable_id)] ?? null;

            if ($days === null && $state->due_on > $today->date) {
                continue;
            }

            $due = $this->daysFrom($today, $days ?? 1 + $spread++ % 6)->date;
            $interval = (int) CarbonImmutable::parse($state->last_reviewed_on)->diffInDays(CarbonImmutable::parse($due));

            if ($interval < 1) {
                throw new LogicException('An item can’t be due on the day it was last recited.');
            }

            // FSRS's stability is the interval at which 90% is remembered,
            // which is the retention the schedule aims for.
            $state->update(['due_on' => $due, 'interval_days' => $interval, 'stability' => $interval]);
        }
    }

    private function key(string $type, int $id): string
    {
        return "{$type}:{$id}";
    }

    private function daysFrom(PracticeDay $day, int $days): PracticeDay
    {
        return PracticeDay::of(CarbonImmutable::parse($day->date)->addDays($days)->toDateString(), $day->timezone);
    }

    private function passage(string $reference): Passage
    {
        return app(AddScripture::class)($this->user, $this->kjv, $reference)->passages[0];
    }

    private function verse(string $reference): Unit
    {
        return app(AddScripture::class)($this->user, $this->kjv, $reference)->units[0];
    }

    /**
     * @param  array<string, array<int|string, string>>  $sections  Each section's texts, by prompt if they have one.
     */
    private function document(string $title, array $sections): Document
    {
        $data = [];

        foreach ($sections as $name => $texts) {
            $units = [];

            foreach ($texts as $prompt => $text) {
                $units[] = ['prompt' => is_string($prompt) ? $prompt : null, 'recitation_text' => $text];
            }

            $data[] = ['title' => $name === '' ? null : $name, 'units' => $units];
        }

        return app(CreateDocument::class)($this->user, $title, $data);
    }

    /**
     * @param  list<Unit|Passage|Document>  $items
     */
    private function collection(string $name, Strictness $strictness, int $threshold, array $items): void
    {
        app(CollectionItems::class)->add(
            $this->user->collections()->create(compact('name', 'strictness', 'threshold')),
            $items,
        );
    }
}
