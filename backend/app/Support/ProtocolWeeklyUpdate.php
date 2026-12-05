<?php

namespace App\Support;

use App\Models\Protocol;
use Illuminate\Support\Facades\DB;

/**
 * The owner's weekly update ("weekupdate") of a running plan.
 *
 * - It opens on the configured day of each seven-plan-day period (customer_settings.weekly_update_day, default day 7)
 *   and stays open until it is filled in, also after the next week has started.
 * - Only the latest week counts: once a later week's update day has passed, an older unfilled week lapses.
 * - Paused days delay the next update.
 * - Once the evaluation opens, two weeks before the last plan day, it takes over: no update after that, and an
 *   unfilled update from the week before lapses. Pauses and extensions move that day along with the plan end.
 */
class ProtocolWeeklyUpdate
{
    /** Before the plan-clock migration, the final three weeks had no new updates. */
    private const LEGACY_WEEKS_WITHOUT_UPDATE_AT_END = 3;

    /**
     * The most recent eligible update, with its storage key and the plan week the owner saw on its due date.
     *
     * @return array{period: int, week: int}|null
     */
    public function openUpdate(Protocol $protocol, ProtocolClock $clock): ?array
    {
        if ($protocol->status !== 'active' || $clock->totalWeeks < 1 || ! $clock->started() || $clock->finished()) {
            return null;
        }
        $evaluationOpens = ProtocolEvaluation::opensOn($clock->planEnd());
        if ($evaluationOpens !== null && $clock->today->toDateString() >= $evaluationOpens) {
            return null;
        }
        $updateDay = (int) ($protocol->customer_settings['weekly_update_day'] ?? 7);
        $cutover = $protocol->minimum_gifts_from?->toDateString();
        $days = 0;
        $due = null;
        foreach ($clock->start->daysUntil($clock->today) as $day) {
            $date = $day->toDateString();
            // Keep historical calendar-week keys for updates already recorded before the plan-clock migration.
            $legacy = $cutover !== null && $date < $cutover;
            $shownWeek = $clock->weekOn($date);
            if (! $legacy && $shownWeek === null) {
                continue;
            }
            $days++;
            if (($days - 1) % 7 + 1 !== $updateDay) {
                continue;
            }
            $period = intdiv($days - 1, 7) + 1;
            $week = $legacy ? $period : $shownWeek;
            if (! $legacy || $week <= $clock->totalWeeks - self::LEGACY_WEEKS_WITHOUT_UPDATE_AT_END) {
                $due = ['period' => $period, 'week' => $week, 'date' => $date];
            }
        }
        if ($due === null || ! $this->activeOn($protocol, $due['date'])) {
            return null;
        }

        return DB::table('protocol_weekly_updates')->where('protocol_id', $protocol->id)->where('week_number', $due['period'])->exists()
            ? null : ['period' => $due['period'], 'week' => $due['week']];
    }

    /** An active interval includes both transition days. Legacy plans may only have recorded closures. */
    private function activeOn(Protocol $protocol, string $date): bool
    {
        if (app(ProtocolCompletion::class)->containsDate($protocol->closed_periods ?? [], $date)) {
            return false;
        }
        $periods = $protocol->intake_active_periods ?? [];
        if ($periods === []) {
            return true;
        }
        foreach ($periods as $period) {
            if ($period['from'] <= $date && ($period['until'] === null || $date <= $period['until'])) {
                return true;
            }
        }

        return false;
    }
}
