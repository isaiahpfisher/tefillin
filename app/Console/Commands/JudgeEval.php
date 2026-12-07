<?php

namespace App\Console\Commands;

use App\Grading\Judge\JudgingFailed;
use App\Grading\Judge\RecitationJudge;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Runs the labelled recitations in tests/Fixtures/judge/cases.json through the
 * judge, which grades Meaning mode, and reports any score outside its
 * expected range. Uses the real API
 * when a key is set, so each run costs a little.
 */
#[Signature('judge:eval {--case= : Run only this case, by number} {--show : Print every verdict in full}')]
#[Description('Check the grader against labelled recitations')]
class JudgeEval extends Command
{
    public function handle(RecitationJudge $judge): int
    {
        /** @var array{cases: list<array{why: string, items: non-empty-list<array{label: string, text: string}>, said: string|non-empty-list<string>, expect: list<array{int, int}>}>} $fixture */
        $fixture = json_decode((string) file_get_contents(base_path('tests/Fixtures/judge/cases.json')), true);
        $only = $this->option('case');
        $failures = 0;
        $rows = [];

        foreach ($fixture['cases'] as $number => $case) {
            if ($only !== null && (int) $only !== $number + 1) {
                continue;
            }

            $started = microtime(true);

            try {
                $verdicts = $judge->judge($case['items'], $case['said']);
            } catch (JudgingFailed $e) {
                $rows[] = [$number + 1, $case['why'], 'error', '', $e->getMessage()];
                $failures++;

                continue;
            }

            $seconds = round(microtime(true) - $started, 1);
            $scores = [];
            $ok = true;

            foreach ($verdicts as $index => $verdict) {
                [$min, $max] = $case['expect'][$index];
                $inRange = $verdict->score >= $min && $verdict->score <= $max;
                $ok = $ok && $inRange;
                $scores[] = ($inRange ? '' : '✗ ').$verdict->score." ({$min}–{$max})";
            }

            $failures += $ok ? 0 : 1;
            $rows[] = [$number + 1, $case['why'], $ok ? 'ok' : 'FAIL', implode(', ', $scores), "{$seconds}s"];

            if ($this->option('show') || ! $ok) {
                foreach ($verdicts as $verdict) {
                    $this->line('  #'.($number + 1)." {$verdict->score}: {$verdict->summary}");
                    $this->line("    said: {$verdict->said}");

                    if ($verdict->heresy !== null) {
                        $this->line("    heresy: {$verdict->heresy}");
                    }

                    foreach ($verdict->notes as $note) {
                        $this->line(sprintf('    - %s%s "%s" [%s] → "%s": %s', $note->counts ? '' : '(free) ', $note->kind->value, $note->reference, $note->context, $note->said, $note->note));
                    }
                }
            }
        }

        $this->table(['#', 'Case', 'Result', 'Scores', 'Time'], $rows);
        $this->line($failures === 0 ? 'Every case is in range.' : "{$failures} case(s) out of range.");

        return $failures === 0 ? self::SUCCESS : self::FAILURE;
    }
}
