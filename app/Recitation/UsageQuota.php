<?php

namespace App\Recitation;

use App\Models\TranscriptionUsage;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Each user's daily allowance of transcribed audio (§5.9). Only the length of
 * final recordings counts, and days follow the 4 AM practice day. A recitation
 * already under way may finish even if it runs over.
 */
class UsageQuota
{
    public function allowanceSeconds(): int
    {
        return config()->integer('tefillin.daily_transcription_minutes') * 60;
    }

    public function usedSeconds(User $user): float
    {
        $seconds = TranscriptionUsage::where('user_id', $user->id)
            ->where('practiced_on', $user->today()->date)
            ->value('seconds');

        return is_numeric($seconds) ? (float) $seconds : 0.0;
    }

    public function isExhausted(User $user): bool
    {
        return $this->usedSeconds($user) >= $this->allowanceSeconds();
    }

    public function record(User $user, float $seconds): void
    {
        DB::transaction(function () use ($user, $seconds) {
            $usage = TranscriptionUsage::where('user_id', $user->id)
                ->where('practiced_on', $user->today()->date)
                ->lockForUpdate()
                ->first();

            if ($usage === null) {
                TranscriptionUsage::create(['user_id' => $user->id, 'practiced_on' => $user->today()->date, 'seconds' => $seconds]);

                return;
            }

            $usage->update(['seconds' => $usage->seconds + $seconds]);
        });
    }

    /**
     * @return array{used_seconds: float, allowance_seconds: int, exhausted: bool}
     */
    public function summary(User $user): array
    {
        return [
            'used_seconds' => round($this->usedSeconds($user), 1),
            'allowance_seconds' => $this->allowanceSeconds(),
            'exhausted' => $this->isExhausted($user),
        ];
    }
}
