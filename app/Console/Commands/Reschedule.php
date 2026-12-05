<?php

namespace App\Console\Commands;

use App\Enums\Grade;
use App\Models\Attempt;
use App\Models\Unit;
use App\Models\User;
use App\Scheduling\Scheduler;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Rebuilds every schedule from its recitations under the current rules
 * (§3.2), such as after the grade bands or FSRS settings change. Each
 * attempt's grade is worked out again from its score and passing score, and
 * the attempts are replayed in order. History is otherwise unchanged.
 */
#[Signature('tefillin:reschedule {--user=* : Only these user ids}')]
#[Description('Re-grade past recitations and rebuild schedules under the current rules')]
class Reschedule extends Command
{
    public function handle(Scheduler $scheduler): int
    {
        $users = User::query()
            ->when($this->option('user') !== [], fn ($query) => $query->whereIn('id', $this->option('user')))
            ->get();

        $units = 0;

        foreach ($users as $user) {
            $user->units()->whereHas('attempts')->with('user')->chunkById(100, function ($chunk) use ($scheduler, $user, &$units) {
                foreach ($chunk as $unit) {
                    $this->replay($scheduler, $user, $unit);
                    $units++;
                }
            });
        }

        $this->info("Rescheduled {$units} verses and cards.");

        return self::SUCCESS;
    }

    private function replay(Scheduler $scheduler, User $user, Unit $unit): void
    {
        DB::transaction(function () use ($scheduler, $user, $unit) {
            $scheduler->reset($unit);

            $unit->attempts()->orderBy('practiced_on')->orderBy('id')->each(function (Attempt $attempt) use ($scheduler, $user, $unit) {
                $grade = Grade::forScore($attempt->accuracy, $attempt->threshold);
                // Midday on the practice day it was recited.
                $at = CarbonImmutable::parse($attempt->practiced_on.' 12:00', $user->timezone);
                $scheduled = $scheduler->apply($unit, $grade, $at);

                $attempt->update([
                    'grade' => $grade,
                    'counted' => $scheduled->counted,
                    'interval_before' => $scheduled->intervalBefore,
                    'interval_after' => $scheduled->state->interval_days,
                ]);
            });
        });
    }
}
