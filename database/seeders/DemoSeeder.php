<?php

namespace Database\Seeders;

use App\Enums\GradingMode;
use App\Grading\Judge\FakeJudge;
use App\Grading\Judge\Note;
use App\Grading\Judge\NoteKind;
use App\Grading\Judge\Verdict;
use App\Library\AddScripture;
use App\Library\CreateDocument;
use App\Library\StarterText;
use App\Library\UnitText;
use App\Models\Document;
use App\Models\RecitationSession;
use App\Models\ReviewState;
use App\Models\Translation;
use App\Models\Unit;
use App\Models\User;
use App\Recitation\RecitationEngine;
use App\Recitation\RecitationPrompts;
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
 * An account with three months of believable history, for demos. It's part of
 * `php artisan migrate:fresh --seed`, which erases the whole database first.
 * To add or reset only the demo account:
 *
 *     php artisan db:seed --class=DemoSeeder
 *
 * Every recitation goes through the app's own recitation engine and
 * scheduling. The account grades for meaning, and Claude isn't called: the
 * seeder writes the verdicts Claude would give, with the same kinds of notes, so the marks and trouble words
 * look real. Dates count back from today, and nothing is random, so it tells
 * the same story each time.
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

    private const FIRST_DAY = 95;

    private const WORDS_PER_SECOND = 2.2;

    /** Points off for each word swap that counts, as Claude takes for a synonym. */
    private const SWAP_COST = 3;

    private User $user;

    private Translation $kjv;

    private FakeTranscriber $transcriber;

    private FakeJudge $judge;

    private RecitationEngine $engine;

    /** @var list<array{units: list<Unit>, daysAgo: int, swaps: array<string, string|array{0: string, 1: string}>, words: int|null, skip: int|null, hintAfter: string|null}> */
    private array $takes = [];

    /** @var array<int, int> Days until each unit is next due, by id. */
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
        $this->judge = new FakeJudge;
        $this->engine = app()->makeWith(RecitationEngine::class, [
            'transcriber' => $this->transcriber,
            'judge' => $this->judge,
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
            'threshold' => 85,
            // Its verdicts are Claude's, and Claude grades Meaning mode (§5.10).
            'grading_mode' => GradingMode::Meaning,
            'created_at' => now()->subDays(self::FIRST_DAY),
        ]);
        $user->save();

        return $user->refresh();
    }

    private function planLibrary(): void
    {
        $this->planPsalm23();
        $this->planCatechism();
        $this->planCreed();
        $this->planEsvTexts();
    }

    /**
     * Memorized: a KJV chapter that's now solid.
     */
    private function planPsalm23(): void
    {
        $psalm = app(AddScripture::class)($this->user, $this->kjv, 'Psalm 23')->units;

        $this->take($psalm, 80, ['I shall not want' => 'I will not want', 'restoreth' => 'restores', 'shadow of death' => 'shadow of darkness'], words: 60);
        $this->take($psalm, 77, ['restoreth' => 'restores', 'shadow of death' => 'shadow of darkness', 'anointest' => 'anoint']);
        $this->take($psalm, 70, ['shadow of death' => 'shadow of darkness']);
        $this->take($psalm, 58, ['for ever' => ['forever', 'The same words run together.']]);
        $this->take($psalm, 33);
        $this->take($psalm, 12);
        // Three weeks or more between reviews counts as memorized.
        $this->due(14, ...$psalm);
    }

    /**
     * Due today: three questions, answered one card at a time.
     */
    private function planCatechism(): void
    {
        $document = $this->starter(StarterText::ShorterCatechism);

        [$end, $rule, $teach, $god] = $document->units()->active()->orderBy('section_id')->orderBy('position')->limit(4)->get()->all();

        $this->take([$end], 62, ['enjoy him forever' => 'love him forever']);
        $this->take([$end], 59);
        $this->take([$end], 48);
        $this->take([$end], 23);
        $this->due(0, $end, $rule, $teach);

        $this->take([$rule], 57, ['contained' => 'found', 'only rule' => 'rule']);
        $this->take([$rule], 55);
        $this->take([$rule], 3);
        $this->take([$teach], 52, ['principally' => 'mainly']);
        $this->take([$teach], 50);
        $this->take([$teach], 6);
        $this->take([$god], 12, ['unchangeable' => 'unchanging', 'holiness, justice' => 'justice, holiness']);
        $this->take([$god], 11, ['unchangeable' => 'unchanging']);
        $this->take([$god], 10);
    }

    private function planCreed(): void
    {
        $creed = array_values($this->starter(StarterText::ApostlesCreed)->units()->active()->orderBy('position')->get()->all());

        $quick = ['quick' => ['living', '“Living” is what “quick” means here, so it isn’t counted.']];
        $sits = ['sitteth on' => ['sits at', 'A modern form of the same words.']];

        $this->take($creed, 92, ['Maker' => 'Creator', ...$sits, ...$quick, 'from thence' => 'from there']);
        $this->take($creed, 89, [...$sits, ...$quick]);
        $this->take($creed, 76, $quick);
        $this->take($creed, 31);

        // Recited today: several kinds of mistake on one results page.
        $this->take(
            $creed,
            0,
            [
                'under Pontius Pilate,' => '',
                'dead, and buried' => 'dead, buried',
                ...$quick,
                'communion of saints' => 'community of saints',
            ],
            hintAfter: 'born of the Virgin',
        );
    }

    /**
     * ESV chapters as custom texts, so the demo works without an ESV key.
     * "ESV" in the title labels them and shows Crossway's notice (§4.3).
     * Together they're 30 verses, well within what may be stored.
     */
    private function planEsvTexts(): void
    {
        /** @var array{texts: array<string, array<string, string>>} $data */
        $data = json_decode((string) file_get_contents(database_path('data/demo-esv.json')), true, flags: JSON_THROW_ON_ERROR);

        $this->planPsalm1($this->document('Psalm 1 (ESV)', $data['texts']['Psalm 1']));
        $this->planGalatians1($this->document('Galatians 1 (ESV)', $data['texts']['Galatians 1']));
    }

    /**
     * Memorized, after one word that was hard to get right.
     *
     * @param  list<Unit>  $psalm
     */
    private function planPsalm1(array $psalm): void
    {
        $scoffers = ['scoffers' => 'mockers'];

        $this->take($psalm, 70, words: 60);
        $this->take($psalm, 67, [...$scoffers, 'meditates' => 'thinks', 'yields' => 'bears', 'wither' => 'fade', 'drives' => 'blows', 'congregation' => 'assembly']);
        $this->take($psalm, 63, [...$scoffers, 'yields' => 'bears', 'drives' => 'blows', 'congregation' => 'assembly']);
        $this->take($psalm, 56, [...$scoffers, 'congregation' => 'assembly']);
        $this->take($psalm, 50, $scoffers);
        $this->take($psalm, 40, $scoffers);
        $this->take($psalm, 25);
        $this->due(0, ...$psalm);
    }

    /**
     * Still being learned: a little further each time, then fewer mistakes.
     *
     * @param  list<Unit>  $galatians
     */
    private function planGalatians1(array $galatians): void
    {
        $mistakes = [
            'accursed' => 'cursed',
            'consult with' => 'speak to',
            'Cephas' => 'Peter',
            'distort' => 'twist',
            'fifteen days' => 'fourteen days',
            'deserting' => 'leaving',
            'astonished' => 'amazed',
            'extremely zealous' => 'very zealous',
            'revelation' => 'vision',
            'regions' => 'lands',
        ];

        $this->take($galatians, 38, $mistakes, words: 110);
        $this->take($galatians, 35, $mistakes, words: 190);
        $this->take($galatians, 31, $mistakes, words: 290);
        $this->take($galatians, 27, $mistakes, skip: 20);
        $this->take($galatians, 22, array_slice($mistakes, 0, 8));
        $this->take($galatians, 17, array_slice($mistakes, 0, 6));
        $this->take($galatians, 12, array_slice($mistakes, 0, 4));
        $this->take($galatians, 7, array_slice($mistakes, 0, 3));
        $this->take($galatians, 2, array_slice($mistakes, 0, 2));
        $this->due(2, ...$galatians);
    }

    /**
     * Plan a recitation. They're recorded later, oldest first, as history and
     * schedules depend on the order.
     *
     * @param  list<Unit>  $units  Verses from one chapter, or cards from one section.
     * @param  array<string, string|array{0: string, 1: string}>  $swaps  What was said in place of what's written. With a note, the swap keeps the meaning and isn't counted.
     * @param  int|null  $words  How many words were said before stopping.
     * @param  int|null  $skip  Which verse was skipped, from 1.
     * @param  string|null  $hintAfter  What had been said when a hint was used.
     */
    private function take(array $units, int $daysAgo, array $swaps = [], ?int $words = null, ?int $skip = null, ?string $hintAfter = null): void
    {
        $this->takes[] = compact('units', 'daysAgo', 'swaps', 'words', 'skip', 'hintAfter');
    }

    private function due(int $days, Unit ...$units): void
    {
        foreach ($units as $unit) {
            $this->dueIn[$unit->id] = $days;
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
     * @param  array{units: list<Unit>, daysAgo: int, swaps: array<string, string|array{0: string, 1: string}>, words: int|null, skip: int|null, hintAfter: string|null}  $take
     */
    private function recite(array $take): RecitationSession
    {
        $session = app(StartRecitation::class)($this->user, array_map(fn (Unit $unit) => $unit->id, $take['units']))->refresh();
        $units = $session->units();
        $texts = array_values(app(UnitText::class)->forUnits($units));
        $verdicts = $this->verdicts($texts, $take);
        $said = implode(' ', array_filter(array_map(fn (Verdict $verdict) => $verdict->said, $verdicts)));

        $this->judge->push($verdicts);

        if (RecitationPrompts::cards($units) !== []) {
            $session->update(['answers' => array_map(fn (Verdict $verdict) => ['text' => $verdict->said, 'seconds' => $this->seconds($verdict->said)], $verdicts)]);

            return $this->engine->finishAnswers($session, count($units));
        }

        if ($take['hintAfter'] !== null) {
            $this->engine->live($session, $this->upTo($said, $take['hintAfter']));
            $this->engine->hint($session, null);
        }

        $this->transcriber->push($said, $this->seconds($said));

        // The fake transcriber never reads the file.
        return $this->engine->finish($session, new File(__FILE__));
    }

    /**
     * What Claude would say about each verse or card.
     *
     * @param  list<string>  $texts
     * @param  array{units: list<Unit>, daysAgo: int, swaps: array<string, string|array{0: string, 1: string}>, words: int|null, skip: int|null, hintAfter: string|null}  $take
     * @return list<Verdict>
     */
    private function verdicts(array $texts, array $take): array
    {
        // A typo here would quietly remove a mistake the demo relies on.
        foreach (array_keys($take['swaps']) as $written) {
            if (! str_contains(implode(' ', $texts), $written)) {
                throw new LogicException("“{$written}” isn’t in the text.");
            }
        }

        $wordsLeft = $take['words'] ?? PHP_INT_MAX;
        $verdicts = [];

        foreach ($texts as $index => $text) {
            $words = explode(' ', $text);

            if ($take['skip'] === $index + 1 || $wordsLeft <= 0) {
                $verdicts[] = new Verdict(0, '', 'Not said.', [new Note(NoteKind::Missed, $text, $text, '', true, 'This verse was left out.')]);

                continue;
            }

            if ($wordsLeft < count($words)) {
                $said = implode(' ', array_slice($words, 0, $wordsLeft));
                $rest = implode(' ', array_slice($words, $wordsLeft));
                $score = (int) floor($wordsLeft / count($words) * 100);
                $wordsLeft = 0;

                $verdicts[] = new Verdict($score, $said, 'Stopped partway through.', [new Note(NoteKind::Missed, $rest, $rest, '', true, 'The rest wasn’t said.')]);

                continue;
            }

            $wordsLeft -= count($words);
            $notes = [];
            $replacements = [];

            foreach ($take['swaps'] as $written => $swap) {
                if (! str_contains($text, $written)) {
                    continue;
                }

                [$instead, $note] = is_array($swap) ? $swap : [$swap, null];
                $notes[] = new Note(
                    $instead === '' ? NoteKind::Missed : NoteKind::Changed,
                    $written,
                    self::context($text, $written),
                    $instead,
                    $note === null,
                    $note ?? self::noteFor($written, $instead),
                );
                $replacements[$written] = $instead;
            }

            $counted = count(array_filter($notes, fn (Note $note) => $note->counts));
            $score = 100 - self::SWAP_COST * $counted;

            $said = (string) preg_replace('/\s+/', ' ', strtr($text, $replacements));

            $verdicts[] = new Verdict($score, $said, match (true) {
                $notes === [] => 'Word for word.',
                $counted === 0 => 'Every word, in your own phrasing here and there.',
                $counted === 1 => 'One word swapped; the meaning held.',
                default => "{$counted} words swapped; the meaning held.",
            }, $notes);
        }

        return $verdicts;
    }

    /**
     * What Claude might say about a word or phrase said differently.
     */
    private static function noteFor(string $written, string $said): string
    {
        if ($said === '') {
            return 'Left out.';
        }

        $writtenWords = explode(' ', mb_strtolower($written));
        $saidWords = explode(' ', mb_strtolower($said));

        return match (true) {
            array_diff($saidWords, $writtenWords) === [] => 'A word or two left out here.',
            count($writtenWords) === 1 && count($saidWords) === 1 => 'Not quite the same meaning.',
            default => 'Not quite the words of the text.',
        };
    }

    /**
     * The fewest words around a phrase that appear only once in the text,
     * with a little either side, so the marks land in the right place.
     */
    private static function context(string $text, string $phrase): string
    {
        $at = (int) strpos($text, $phrase);
        $before = substr($text, 0, $at);
        $after = substr($text, $at + strlen($phrase));

        for ($words = 2; $words < 20; $words++) {
            preg_match('/(?:\S+\s+){0,'.$words.'}$/u', $before, $start);
            preg_match('/^(?:\s*\S+){0,'.$words.'}/u', $after, $end);
            $context = trim(($start[0] ?? '').$phrase.($end[0] ?? ''));

            if (substr_count($text, $context) === 1) {
                return $context;
            }
        }

        return $phrase;
    }

    private function seconds(string $said): float
    {
        return round(max(1, str_word_count($said)) / self::WORDS_PER_SECOND, 1);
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
     * sense the next time it's recited. Anything else that would be overdue is
     * spread over the next week.
     */
    private function setDueDates(): void
    {
        $today = $this->user->today();
        $spread = 0;

        foreach (ReviewState::where('user_id', $this->user->id)->orderBy('id')->get() as $state) {
            $days = $this->dueIn[$state->reviewable_id] ?? null;

            if ($days === null && $state->due_on > $today->date) {
                continue;
            }

            $due = $this->daysFrom($today, $days ?? 1 + $spread++ % 6)->date;
            $interval = (int) CarbonImmutable::parse($state->last_reviewed_on)->diffInDays(CarbonImmutable::parse($due));

            if ($interval < 1) {
                throw new LogicException('A verse or card can’t be due on the day it was last recited.');
            }

            // FSRS's stability is the interval at which 90% is remembered,
            // which is the retention the schedule aims for.
            $state->update(['due_on' => $due, 'interval_days' => $interval, 'stability' => $interval]);
        }
    }

    private function daysFrom(PracticeDay $day, int $days): PracticeDay
    {
        return PracticeDay::of(CarbonImmutable::parse($day->date)->addDays($days)->toDateString(), $day->timezone);
    }

    private function starter(StarterText $text): Document
    {
        return app(CreateDocument::class)($this->user, $text->title(), $text->sections());
    }

    /**
     * A text with one section, a verse to each card, with its reference as the prompt.
     *
     * @param  array<string, string>  $verses  The text of each verse, by reference.
     * @return list<Unit>
     */
    private function document(string $title, array $verses): array
    {
        $units = [];

        foreach ($verses as $reference => $text) {
            $units[] = ['prompt' => $reference, 'recitation_text' => $text];
        }

        $document = app(CreateDocument::class)($this->user, $title, [['title' => null, 'units' => $units]]);

        return array_values($document->units()->orderBy('position')->get()->all());
    }
}
