<?php

namespace App\Console\Commands;

use App\Enums\Strictness;
use App\Grading\GradingSettings;
use App\Grading\Meaning\MeaningOutcome;
use App\Grading\Meaning\MeaningResult;
use App\Grading\Meaning\SemanticVerseChecker;
use App\Grading\RecitationGrader;
use App\Models\Attempt;
use App\Models\Translation;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;

/**
 * Tunes Meaning mode's thresholds (§5.3) against recitations labelled correct
 * (the meaning was kept) or incorrect.
 *
 * Cases come from tests/Fixtures/meaning/{code}.json, a hand-written seed set,
 * and storage/app/meaning-calibration/{code}.json, real recitations exported
 * with --export and labelled by hand. Each is graded exactly as the app would
 * grade it, through the running meaning service.
 */
#[Signature('meaning:calibrate
    {--translation=KJV : Translation code, or "custom" for your own texts}
    {--export : Export recent imperfect recitations for labelling instead}
    {--limit=200 : How many recitations to export}')]
#[Description('Report Meaning-mode scores for labelled recitations, to tune the thresholds')]
class CalibrateMeaning extends Command
{
    private const THRESHOLDS = [0.6, 0.65, 0.7, 0.75, 0.8, 0.85, 0.9, 0.95];

    public function handle(RecitationGrader $grader, SemanticVerseChecker $checker): int
    {
        $code = strtoupper((string) $this->option('translation'));

        return $this->option('export') ? $this->export($code) : $this->report($code, $grader, $checker);
    }

    private function export(string $code): int
    {
        $translation = $code === 'CUSTOM' ? null : Translation::where('code', $code)->first();

        if ($code !== 'CUSTOM' && $translation === null) {
            $this->error("No translation with code {$code}.");

            return self::FAILURE;
        }

        // A unit recited in a passage has its transcript on the passage attempt,
        // so only units recited on their own are exported.
        $attempts = Attempt::query()
            ->where('attemptable_type', 'unit')
            ->whereNotNull('transcript')
            ->whereNotNull('target_text')
            ->where('accuracy', '<', 100)
            ->where('translation_id', $translation?->id)
            ->latest('id')
            ->limit((int) $this->option('limit'))
            ->get();

        $path = $this->labelledPath($code);
        $existing = collect($this->load($path))->keyBy('attempt_id');

        $cases = $attempts->map(fn (Attempt $attempt) => [
            'attempt_id' => $attempt->id,
            'reference' => $attempt->target_text,
            'attempt' => $attempt->transcript,
            // Keep labels already given.
            'label' => $existing->get($attempt->id)['label'] ?? null,
        ])->values()->all();

        File::ensureDirectoryExists(dirname($path));
        File::put($path, json_encode(['translation' => $code, 'cases' => $cases], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");

        $this->info(count($cases)." recitations written to {$path}.");
        $this->line('Set each "label" to "correct" (the meaning was kept) or "incorrect", then run this again without --export.');

        return self::SUCCESS;
    }

    private function report(string $code, RecitationGrader $grader, SemanticVerseChecker $checker): int
    {
        $cases = array_values(array_filter(
            [...$this->load(base_path('tests/Fixtures/meaning/'.strtolower($code).'.json')), ...$this->load($this->labelledPath($code))],
            fn (array $case) => in_array($case['label'] ?? null, ['correct', 'incorrect'], true),
        ));

        if ($cases === []) {
            $this->error("No labelled cases for {$code}. Run with --export to collect some.");

            return self::FAILURE;
        }

        $translation = $code === 'CUSTOM' ? null : $code;
        $current = SemanticVerseChecker::thresholdFor($translation);
        // The default score needed to pass (§5.7). In a unit that passes on its
        // words, meaning can only raise the grade.
        $settings = new GradingSettings(Strictness::Meaning, 95);
        $rows = [];
        $results = [];

        foreach ($cases as $case) {
            $graded = $grader->gradePassage([$case['reference']], $case['attempt'], $settings);
            $check = $checker->check($graded, [$case['reference']], [], $translation);
            $result = $check->units[0];

            if ($result->outcome === MeaningOutcome::Unavailable) {
                $this->error('The meaning service is unavailable. Start it (meaning-service/README.md) and set MEANING_BASE_URL.');

                return self::FAILURE;
            }

            $results[] = [$case['label'] === 'correct', $result];
            $rows[] = [
                $case['label'],
                $this->predicts($result, $current) ? 'correct' : 'incorrect',
                $result->score() === null ? '—' : number_format($result->score(), 3),
                $result->kept === null ? '—' : sprintf('%.0f%%', $result->kept * 100),
                $check->graded->units[0]->grade->value,
                $this->reason($result),
                mb_strimwidth($case['attempt'], 0, 60, '…'),
            ];
        }

        $this->info(sprintf('%d labelled %s cases. Current threshold: %.2f. Model: %s.', count($cases), $code, $current, $this->model($results)));
        $this->table(['Label', 'Predicted', 'Score', 'Kept', 'Grade', 'Why', 'Said'], $rows);

        $sweep = array_map(fn (float $threshold) => $this->evaluate($results, $threshold), self::THRESHOLDS);
        $this->table(
            ['Threshold', 'Accuracy', 'Wrongly passed', 'Wrongly failed'],
            array_map(fn (array $row) => [
                number_format($row['threshold'], 2).($row['threshold'] === $current ? ' (current)' : ''),
                sprintf('%.0f%%', $row['accuracy'] * 100),
                $row['false_pass'],
                $row['false_fail'],
            ], $sweep),
        );

        // Most accurate; on a tie, the stricter one, since passing a changed meaning is worse.
        usort($sweep, fn (array $a, array $b) => [$b['accuracy'], $b['threshold']] <=> [$a['accuracy'], $a['threshold']]);
        $best = $sweep[0];
        $env = $translation === null ? 'MEANING_THRESHOLD' : "MEANING_THRESHOLD_{$code}";

        $this->info(sprintf('Best threshold: %.2f (%.0f%% accurate). Set %s=%.2f in .env to use it.', $best['threshold'], $best['accuracy'] * 100, $env, $best['threshold']));

        return self::SUCCESS;
    }

    /**
     * What the app would decide at this threshold.
     */
    private function predicts(MeaningResult $result, float $threshold): bool
    {
        return match (true) {
            in_array($result->outcome, [MeaningOutcome::NotNeeded, MeaningOutcome::Raised], true) => true,
            $result->failedGuard(), $result->outcome === MeaningOutcome::Incomplete => false,
            default => $result->score() === null || $result->score() >= $threshold,
        };
    }

    /**
     * @param  list<array{bool, MeaningResult}>  $results
     * @return array{threshold: float, accuracy: float, false_pass: int, false_fail: int}
     */
    private function evaluate(array $results, float $threshold): array
    {
        $falsePass = 0;
        $falseFail = 0;

        foreach ($results as [$correct, $result]) {
            $predicted = $this->predicts($result, $threshold);
            $falsePass += (int) ($predicted && ! $correct);
            $falseFail += (int) (! $predicted && $correct);
        }

        return [
            'threshold' => $threshold,
            'accuracy' => 1 - ($falsePass + $falseFail) / count($results),
            'false_pass' => $falsePass,
            'false_fail' => $falseFail,
        ];
    }

    private function reason(MeaningResult $result): string
    {
        if (in_array($result->outcome, [MeaningOutcome::NotNeeded, MeaningOutcome::Raised], true)) {
            return 'word check passed';
        }

        if ($result->outcome === MeaningOutcome::Incomplete) {
            return 'too much left out';
        }

        foreach ($result->clauses as $clause) {
            if ($clause->status->isRejection() && $clause->score === null) {
                return $clause->status->value.($clause->detail === null ? '' : ": {$clause->detail}");
            }
        }

        return 'score';
    }

    /**
     * @param  list<array{bool, MeaningResult}>  $results
     */
    private function model(array $results): string
    {
        foreach ($results as [, $result]) {
            if ($result->model !== null) {
                return $result->model;
            }
        }

        return 'not called';
    }

    private function labelledPath(string $code): string
    {
        return storage_path('app/meaning-calibration/'.strtolower($code).'.json');
    }

    /**
     * @return list<array{reference: string, attempt: string, label: string|null, attempt_id?: int}>
     */
    private function load(string $path): array
    {
        if (! File::exists($path)) {
            return [];
        }

        $data = json_decode(File::get($path), true);

        if (! is_array($data) || ! is_array($data['cases'] ?? null)) {
            throw new InvalidArgumentException("{$path} isn't a calibration file.");
        }

        return array_values($data['cases']);
    }
}
