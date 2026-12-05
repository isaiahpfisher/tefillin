<?php

namespace App\Progress;

use App\Bible\VerseRange;
use App\Models\Attempt;
use App\Models\Unit;
use App\Models\User;
use App\Recitation\RecitationPrompts;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The parts of the progress page meant to show how far the user has come
 * (§8.2): words memorized, milestones, every chapter and text at a glance,
 * scores over time, and what's improved or keeps going wrong.
 */
class ProgressHighlights
{
    private const SCORE_WEEKS = 12;

    private const MOST_IMPROVED = 3;

    /** A verse or card must have gained at least this much to count as improved. */
    private const LEAST_IMPROVEMENT = 5;

    private const TROUBLE_SHOWN = 4;

    private const TROUBLE_DAYS = 90;

    public function __construct(private TroubleWords $trouble) {}

    /**
     * @return array<string, mixed>
     */
    public function for(User $user, CarbonImmutable $today, int $streak, int $longestStreak): array
    {
        $units = $user->units()->active()->with(['reviewState', 'translation', 'section.document'])->get();
        $attempts = Attempt::where('user_id', $user->id)
            ->where('attemptable_type', 'unit')
            ->whereIn('attemptable_id', $units->pluck('id'))
            ->orderBy('id')
            ->get(['id', 'attemptable_id', 'accuracy', 'practiced_on', 'transcript', 'target_text', 'notes']);
        $byUnit = [];

        foreach ($attempts as $attempt) {
            $byUnit[$attempt->attemptable_id][] = $attempt;
        }

        $memorized = $units->filter(fn (Unit $unit) => $unit->reviewState?->isMature() === true);
        $words = $this->words($memorized, $byUnit);
        $box = $this->box($units);

        return [
            'words' => $words,
            'recitations' => $attempts->count(),
            'box' => $box,
            'weekly_scores' => $this->weeklyScores($attempts, $today),
            'improved' => $this->improved($units, $byUnit),
            'trouble' => $this->trouble($units, $byUnit, $today),
            'milestones' => $this->milestones(
                recitations: $attempts->count(),
                memorized: $memorized->count(),
                perfect: $attempts->where('accuracy', '>=', 100)->count(),
                longestStreak: max($streak, $longestStreak),
                words: $words,
                whole: count(array_filter($box, fn (array $group) => ! in_array('new', $group['cells'], true) && ! in_array('learning', $group['cells'], true))),
            ),
        ];
    }

    /**
     * Words in the memorized verses and cards, from the text of their latest
     * recitation. ESV attempts keep no text (§4.3), so theirs comes from what
     * was said, which for a memorized verse is close.
     *
     * @param  Collection<int, Unit>  $memorized
     * @param  array<int, non-empty-list<Attempt>>  $byUnit
     */
    private function words(Collection $memorized, array $byUnit): int
    {
        return $memorized->sum(function (Unit $unit) use ($byUnit) {
            $unitAttempts = $byUnit[$unit->id] ?? [];
            $latest = end($unitAttempts);

            return $latest === false ? 0 : str_word_count((string) ($latest->target_text ?? $latest->transcript));
        });
    }

    /**
     * Every chapter and text, with each verse or card in order as new,
     * learning (practicing, on screen), or memorized.
     *
     * @param  Collection<int, Unit>  $units
     * @return list<array{label: string, detail: string, url: string, cells: list<string>}>
     */
    private function box(Collection $units): array
    {
        $groups = [];
        $state = fn (Unit $unit) => match (true) {
            $unit->reviewState === null => 'new',
            $unit->reviewState->isMature() => 'memorized',
            default => 'learning',
        };

        $scripture = $units->filter(fn (Unit $unit) => $unit->translation_id !== null)
            ->sortBy(fn (Unit $unit) => sprintf('%06d %03d %03d %03d', $unit->translation_id, $unit->book?->value, $unit->chapter, $unit->verse))
            ->groupBy(fn (Unit $unit) => "{$unit->translation_id}:{$unit->book?->value}:{$unit->chapter}");

        foreach ($scripture as $chapterUnits) {
            /** @var Unit $first */
            $first = $chapterUnits->first();
            $range = $first->verseRange();

            if ($range === null || $first->translation === null) {
                continue;
            }

            $groups[] = [
                'label' => VerseRange::labelVerses($range->book, $range->chapter, $chapterUnits->pluck('verse')->map(intval(...))),
                'detail' => $first->translation->code,
                'url' => route('library.chapter', [$first->translation->code, $range->book->value, $range->chapter]),
                'cells' => array_values($chapterUnits->map($state)->all()),
            ];
        }

        $texts = $units->filter(fn (Unit $unit) => $unit->section?->document !== null)
            ->sortBy([['section.position', 'asc'], ['position', 'asc']])
            ->groupBy(fn (Unit $unit) => (int) $unit->section?->document_id);

        foreach ($texts->sortBy(fn (Collection $group) => $group->first()?->section?->document?->title) as $documentUnits) {
            $document = $documentUnits->first()?->section?->document;

            if ($document === null) {
                continue;
            }

            $groups[] = [
                'label' => $document->title,
                'detail' => $documentUnits->count() === 1 ? '1 card' : "{$documentUnits->count()} cards",
                'url' => route('documents.show', $document),
                'cells' => array_values($documentUnits->map($state)->all()),
            ];
        }

        return $groups;
    }

    /**
     * The average score each week, oldest first, ending with this week.
     *
     * @param  Collection<int, Attempt>  $attempts
     * @return list<array{week: string, average: float|null, count: int}>
     */
    private function weeklyScores(Collection $attempts, CarbonImmutable $today): array
    {
        $start = $today->startOfWeek(CarbonImmutable::SUNDAY)->subWeeks(self::SCORE_WEEKS - 1);
        $weeks = $attempts
            ->filter(fn (Attempt $attempt) => CarbonImmutable::parse($attempt->practiced_on) >= $start)
            ->groupBy(fn (Attempt $attempt) => CarbonImmutable::parse($attempt->practiced_on)->startOfWeek(CarbonImmutable::SUNDAY)->toDateString());
        $scores = [];

        for ($week = $start; $week <= $today; $week = $week->addWeek()) {
            $inWeek = $weeks->get($week->toDateString());

            $scores[] = [
                'week' => $week->toDateString(),
                'average' => $inWeek === null ? null : round((float) $inWeek->avg('accuracy'), 1),
                'count' => $inWeek?->count() ?? 0,
            ];
        }

        return $scores;
    }

    /**
     * The verses and cards whose score has risen most, from their first
     * recitation to their latest.
     *
     * @param  Collection<int, Unit>  $units
     * @param  array<int, non-empty-list<Attempt>>  $byUnit
     * @return list<array{item_id: int, label: string, first: int, latest: int}>
     */
    private function improved(Collection $units, array $byUnit): array
    {
        return array_values($units
            ->map(function (Unit $unit) use ($byUnit) {
                $attempts = $byUnit[$unit->id] ?? [];

                if (count($attempts) < 2) {
                    return null;
                }

                return [
                    'item_id' => $unit->id,
                    'label' => RecitationPrompts::forUnit($unit),
                    'first' => (int) round($attempts[0]->accuracy),
                    'latest' => (int) round($attempts[count($attempts) - 1]->accuracy),
                ];
            })
            ->filter(fn (?array $item) => $item !== null && $item['latest'] - $item['first'] >= self::LEAST_IMPROVEMENT)
            ->sortByDesc(fn (array $item) => $item['latest'] - $item['first'])
            ->take(self::MOST_IMPROVED)
            ->all());
    }

    /**
     * Words that keep going wrong lately, with the verse or card they're in.
     *
     * @param  Collection<int, Unit>  $units
     * @param  array<int, non-empty-list<Attempt>>  $byUnit
     * @return list<array{item_id: int, label: string, translation: string|null, word: string, said: string|null, attempts: int}>
     */
    private function trouble(Collection $units, array $byUnit, CarbonImmutable $today): array
    {
        $since = $today->subDays(self::TROUBLE_DAYS);
        $words = [];

        foreach ($units as $unit) {
            $recent = array_filter($byUnit[$unit->id] ?? [], fn (Attempt $attempt) => CarbonImmutable::parse($attempt->practiced_on) >= $since);

            if ($recent === []) {
                continue;
            }

            foreach ($this->trouble->from($recent) as $word) {
                $words[] = ['item_id' => $unit->id, 'label' => RecitationPrompts::forUnit($unit), 'translation' => $unit->translationCode(), ...$word];
            }
        }

        usort($words, fn (array $a, array $b) => $b['attempts'] <=> $a['attempts']);

        // A word that goes wrong in several verses is shown once, where it's worst.
        $once = [];

        foreach ($words as $word) {
            $once[mb_strtolower($word['word'])] ??= $word;
        }

        return array_slice(array_values($once), 0, self::TROUBLE_SHOWN);
    }

    /**
     * @return list<array{key: string, title: string, detail: string, current: int, target: int}>
     */
    private function milestones(int $recitations, int $memorized, int $perfect, int $longestStreak, int $words, int $whole): array
    {
        $milestones = [
            ['first-recitation', 'First recitation', 'Say something from memory', $recitations, 1],
            ['perfect', 'Word perfect', 'Score 100% on a recitation', $perfect, 1],
            ['first-memorized', 'First one memorized', 'Keep a verse or card for three weeks', $memorized, 1],
            ['week-streak', 'A week running', 'Practice seven days in a row', $longestStreak, 7],
            ['hundred-words', '100 words', 'Memorize 100 words', $words, 100],
            ['whole', 'The whole thing', 'Memorize every verse of a chapter or every card of a text', $whole, 1],
            ['ten-memorized', 'Ten memorized', 'Memorize ten verses or cards', $memorized, 10],
            ['month-streak', 'A month running', 'Practice 30 days in a row', $longestStreak, 30],
            ['thousand-words', '1,000 words', 'Memorize 1,000 words', $words, 1000],
        ];

        return array_map(fn (array $milestone) => array_combine(['key', 'title', 'detail', 'current', 'target'], $milestone), $milestones);
    }
}
