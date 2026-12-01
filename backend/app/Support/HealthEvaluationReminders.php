<?php

namespace App\Support;

use App\Mail\HealthEvaluationMail;
use App\Models\PlusPage;
use App\Models\Protocol;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Mails (and pushes) about the health evaluation. Day 0 is the day the evaluation opens, 14 days before the last day:
 * an invitation on day 0 (or the first run after), reminders on days 5, 6 and 7 while it is not sent. Discount
 * reminders on days 5, 6 and 7 after the last day only when switched on, after a visible "follow-up" advice, and while
 * no newer plan exists for the horse. Every kind goes out at most once per destination.
 */
class HealthEvaluationReminders
{
    public function send(Protocol $protocol, CarbonImmutable $now): int
    {
        $service = app(ProtocolEvaluation::class);
        $record = $service->record($protocol);
        $timing = $service->timingFor($protocol, $now, $record);
        if (! $timing['available'] || ! $timing['endsOn']) {
            return 0;
        }
        $owner = $protocol->horse->owner;
        if (! $owner || $owner->disabled_at || $protocol->horse->status !== 'active' || blank($owner->email)) {
            return 0;
        }
        // Not in the middle of the night: from nine in the morning.
        $localNow = $now->setTimezone(ProtocolEvaluation::TIMEZONE);
        if ($localNow->hour < 9) {
            return 0;
        }
        $today = $localNow->startOfDay();
        $end = CarbonImmutable::parse($timing['endsOn'], ProtocolEvaluation::TIMEZONE);
        $open = CarbonImmutable::parse($timing['opensOn'], ProtocolEvaluation::TIMEZONE);
        $day = (int) $open->diffInDays($today, false);
        $afterEnd = (int) $end->diffInDays($today, false);
        $kind = null;
        if (! $record?->submitted_at) {
            $kind = match (true) {
                $day >= 0 && $day <= 4 => 'open',
                in_array($day, [5, 6, 7], true) => 'reminder_'.$day,
                default => null,
            };
        } elseif (in_array($afterEnd, [5, 6, 7], true) && app(HealthEvaluationSettings::class)->get()->discount_mails
            && ($service->ownerAdvice($record)['outcome'] ?? null) === 'follow_up'
            && ! Protocol::where('horse_id', $protocol->horse_id)->whereKeyNot($protocol->id)->where('created_at', '>', $protocol->created_at)->exists()) {
            $kind = 'discount_'.$afterEnd;
        }
        if (! $kind) {
            return 0;
        }
        $price = (int) (PlusPage::current()->protocol_price_cents ?? 14700);
        $money = fn (int $cents) => '€'.number_format($cents / 100, 2, ',', '.');
        $date = fn (string $d) => CarbonImmutable::parse($d, ProtocolEvaluation::TIMEZONE)->locale('nl')->translatedFormat('j F');
        $mail = new HealthEvaluationMail($kind, $this->firstName($owner), $protocol->horse->name, $date($timing['endsOn']),
            $date($timing['submissionUntil']), $date($timing['discountUntil']),
            $money((int) round($price * (100 - ProtocolEvaluation::FOLLOW_UP_DISCOUNT_PERCENT) / 100)), $money($price));

        $sent = $this->deliver($protocol, $kind, 'mail', function () use ($owner, $mail) {
            if (app(CustomerNotificationMail::class)->deliveryHold() !== null) {
                return false;
            }
            Mail::to($owner->email)->send($mail);

            return true;
        }, $now);
        if ($owner->notifications_on && $owner->notificationPreferences?->reminder_protocol) {
            $payload = ['title' => $mail->subjectLine(), 'body' => $mail->pushBody(),
                'data' => ['type' => 'evaluation_reminder', 'userId' => $owner->id, 'horseId' => $protocol->horse_id, 'protocolId' => $protocol->id]];
            $push = app(IntakePush::class);
            foreach ($push->destinations($owner) as $key => $destination) {
                $sent += $this->deliver($protocol, $kind, substr($key, 0, 80), fn () => $push->send($owner, $destination, $payload), $now);
            }
        }

        return $sent;
    }

    /** Claims the delivery first, so a parallel run cannot send it twice; a failure releases the claim for a retry. */
    private function deliver(Protocol $protocol, string $kind, string $destination, callable $send, CarbonImmutable $now): int
    {
        $key = ['protocol_id' => $protocol->id, 'kind' => $kind, 'destination' => $destination];
        if (! DB::table('protocol_evaluation_deliveries')->insertOrIgnore($key + ['sent_at' => $now])) {
            return 0;
        }
        try {
            if ($send()) {
                return 1;
            }
        } catch (Throwable $error) {
            report($error);
        }
        DB::table('protocol_evaluation_deliveries')->where($key)->delete();

        return 0;
    }

    private function firstName($user): string
    {
        return trim(explode(' ', trim((string) $user->name))[0] ?? '') ?: 'daar';
    }
}
