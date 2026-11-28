<?php

namespace App\Console\Commands;

use App\Models\Protocol;
use App\Support\HealthEvaluationReminders;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Throwable;

class SendHealthEvaluationReminders extends Command
{
    protected $signature = 'evaluations:send-reminders';

    protected $description = 'Send the health evaluation invitation, its reminders and (when switched on) the follow-up discount reminders';

    public function handle(HealthEvaluationReminders $reminders): int
    {
        $sent = 0;
        $failed = false;
        Protocol::whereIn('status', ['active', 'completed'])->whereNotNull('published_at')->whereNotNull('started_at')
            ->with('horse.owner.notificationPreferences', 'phases.weeks')
            ->chunkById(100, function ($protocols) use ($reminders, &$sent, &$failed) {
                foreach ($protocols as $protocol) {
                    try {
                        $sent += $reminders->send($protocol, CarbonImmutable::now());
                    } catch (Throwable $exception) {
                        $failed = true;
                        report($exception);
                        $this->error('Evaluation reminder failed for protocol '.$protocol->id.'; a later run will retry.');
                    }
                }
            });
        $this->info("Sent {$sent} health evaluation messages.");

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
