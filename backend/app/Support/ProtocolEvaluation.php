<?php

namespace App\Support;

use App\Models\PlusPage;
use App\Models\Protocol;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class ProtocolEvaluation
{
    public const TIMEZONE = 'Europe/Amsterdam';

    /** Discount on a follow-up plan bought within a week after the last day. */
    public const FOLLOW_UP_DISCOUNT_PERCENT = 20;

    public const QUESTIONS = [
        'c12e1000-0000-4000-8000-000000000001' => 'Hoe gaat het nu met je paard? Welke veranderingen merk je sinds de start?',
        'c12e1000-0000-4000-8000-000000000002' => 'Welke oorspronkelijke klachten zijn verbeterd, gelijk gebleven of verergerd? Zijn er nieuwe klachten?',
        'c12e1000-0000-4000-8000-000000000003' => 'Hoe is het gelukt om de adviezen over voeding, beweging, huisvesting en management uit te voeren?',
        'c12e1000-0000-4000-8000-000000000004' => 'Hoe is het geven van de kruiden en producten gegaan? Wat heb je wel of niet kunnen geven?',
        'c12e1000-0000-4000-8000-000000000005' => 'Wat werkte goed en wat vond je lastig tijdens het herstelplan?',
        'c12e1000-0000-4000-8000-000000000006' => 'Waar wil je de komende periode aan werken? Wat wil je met je therapeut bespreken?',
    ];

    /** The stored draft or submission of a protocol, if any. */
    public function record(Protocol $protocol): ?object
    {
        return DB::table('protocol_evaluations')->where('protocol_id', $protocol->id)->first();
    }

    /**
     * An evaluation stays with the owner who wrote it. After the horse changes owner,
     * the new owner can neither read nor overwrite it; the therapist still sees it.
     */
    public function writtenByAnotherOwner(Protocol $protocol, ?object $record): bool
    {
        return $record !== null && $record->user_id !== $protocol->horse->owner_id;
    }

    public function questions(Protocol $protocol): array
    {
        return $this->questionsFrom($this->record($protocol));
    }

    /** Version 1 (open questions) only for an evaluation already started that way; everything new is version 2. */
    public function schemaVersion(?object $record): int
    {
        return $record ? (int) ($record->schema_version ?? 1) : HealthEvaluationForm::VERSION;
    }

    /** The version 2 form: the stored one once started, else built from the current intake. */
    public function form(Protocol $protocol, ?object $record): array
    {
        $stored = $record?->questions ? json_decode($record->questions, true) : null;

        return is_array($stored) && ($stored['version'] ?? null) === HealthEvaluationForm::VERSION ? $stored : app(HealthEvaluationForm::class)->definition($protocol);
    }

    /** A published advice remains visible when automatic publication is switched off. */
    public function adviceVisible(?object $record): bool
    {
        return $record && $record->submitted_at && $record->advice_computed
            && ($record->advice_published_at || $record->advice_confirmed_at);
    }

    /**
     * True while the follow-up runs through the evaluation: open, within the discount week, and not advised as stable.
     * The follow-up offer is shown then; the ordinary EquiBoost purchase card is not.
     */
    public function followUpWindow(Protocol $protocol, CarbonImmutable $now): bool
    {
        $record = $this->record($protocol);
        $timing = $this->timingFor($protocol, $now, $record);

        return $timing['acceptingAnswers'] && ($this->ownerAdvice($record)['outcome'] ?? null) !== 'stable';
    }

    /** The evaluation closed (one week after the last day) without being sent: "Evaluatie ontbreekt" in the admin. */
    public function missing(Protocol $protocol, CarbonImmutable $now): bool
    {
        if (! $protocol->published_at || ! $protocol->started_at || ! in_array($protocol->status, ['active', 'completed'], true)) {
            return false;
        }
        $record = $this->record($protocol);
        if ($record?->submitted_at) {
            return false;
        }
        $timing = $this->evaluationTiming($protocol, $now, false, true);

        return $timing['closed'];
    }

    /** The uploaded photos of an evaluation. @return list<array{id: string, slot: string, url: string}> */
    public function photos(Protocol $protocol): array
    {
        return DB::table('protocol_evaluation_photos')->where('protocol_id', $protocol->id)->orderBy('created_at')->get(['id', 'slot'])
            ->map(fn ($p) => ['id' => $p->id, 'slot' => $p->slot, 'url' => '/api/evaluation-photos/'.$p->id])->all();
    }

    /** The advice as the owner sees it, or null while it is not visible. */
    public function ownerAdvice(?object $record): ?array
    {
        if (! $this->adviceVisible($record)) {
            return null;
        }
        $stored = json_decode($record->advice_reasons ?? 'null', true) ?: [];
        $outcome = $record->advice_final ?? $record->advice_computed;

        // Reasons explain a follow-up; a therapist who chose "stable" overrides them.
        return ['outcome' => $outcome, 'reasons' => $outcome === 'follow_up' ? ($stored['points'] ?? $stored['reasons'] ?? []) : [],
            'improvements' => $stored['improvements'] ?? null];
    }

    /** The questions frozen in a stored evaluation ($record from record()), else the active ones. */
    public function questionsFrom(?object $record): array
    {
        return $record?->questions ? json_decode($record->questions, true) : DB::table('protocol_evaluation_questions')
            ->where('active', true)->orderBy('order')->orderBy('id')->pluck('label', 'id')->all();
    }

    public function questionVersion(array $questions): string
    {
        return hash('sha256', json_encode($questions));
    }

    public function timing(Protocol $protocol, CarbonImmutable $now): array
    {
        return $this->timingFor($protocol, $now, $this->record($protocol));
    }

    /** timing() for an already fetched record() of this protocol. */
    public function timingFor(Protocol $protocol, CarbonImmutable $now, ?object $record): array
    {
        $timing = $this->evaluationTiming($protocol, $now, (bool) $record?->submitted_at, ! $this->writtenByAnotherOwner($protocol, $record));
        // Legacy evaluations offered renewal after submission without computing an advice.
        return $timing + ['discountEligible' => $timing['acceptingAnswers'] && $timing['submitted']
            && ($this->schemaVersion($record) === 1 || ($this->ownerAdvice($record)['outcome'] ?? null) === 'follow_up')];
    }

    /**
     * The first day the evaluation opens: two weeks before the last plan day. The weekly updates stop that day
     * (ProtocolWeeklyUpdate), so the week before is the last one. $planEnd is ProtocolClock::planEnd(), the first
     * date after the plan.
     */
    public static function opensOn(?string $planEnd): ?string
    {
        return $planEnd ? CarbonImmutable::parse($planEnd, self::TIMEZONE)->subDays(15)->toDateString() : null;
    }

    private function evaluationTiming(Protocol $protocol, CarbonImmutable $now, bool $submitted, bool $ownerMatches): array
    {
        // Use one business timezone for the offer; client timezone cannot extend a discount.
        $today = $now->setTimezone(self::TIMEZONE)->startOfDay();
        $protocol->loadMissing('phases.weeks');
        $weeks = $protocol->scheduledWeeks();
        // The last plan day on the plan clock: pauses and catching up move the end.
        // Keep the projection a completed plan had on its last day, so its deadline stays fixed.
        $lastDay = app(ProtocolCompletion::class)->lastPlanDay($protocol);
        $asOf = $lastDay ? $today->min(CarbonImmutable::parse($lastDay, self::TIMEZONE)) : $today;
        $after = $protocol->started_at && $weeks > 0 ? ProtocolClock::for($protocol, $asOf)->planEnd() : null;
        // Completed on an unknown day: the clock cannot place the end, so the planned end stands.
        if ($after && app(ProtocolCompletion::class)->unknownEnd($protocol)) {
            $after = CarbonImmutable::parse($protocol->started_at->toDateString(), self::TIMEZONE)->addWeeks($weeks)->toDateString();
        }
        $end = $after ? CarbonImmutable::parse($after, self::TIMEZONE)->subDay() : null;
        $opens = self::opensOn($after);
        $deadline = $end?->addWeek();
        $expires = $deadline?->addDay();
        $closed = $expires !== null && $now->gte($expires);
        $available = $end && $protocol->published_at && $protocol->published_at->lte($now)
            && in_array($protocol->status, ['active', 'completed'], true) && $today->toDateString() >= $opens
            && ($submitted || ! $closed)
            && $ownerMatches;
        $withinWindow = $available && ! $closed;
        return ['available' => $available, 'acceptingAnswers' => $withinWindow, 'closed' => $closed,
            'endsOn' => $end?->toDateString(), 'opensOn' => $opens,
            // Home words its notice by these: already sent, or closed before the scheduled end.
            'submitted' => (bool) ($available && $submitted), 'completed' => $protocol->status === 'completed',
            'daysRemaining' => $end ? (int) $today->diffInDays($end, false) : null,
            'submissionUntil' => $deadline?->toDateString(), 'discountUntil' => $deadline?->toDateString(),
            'discountExpiresAt' => $expires?->toIso8601ZuluString()];
    }

    /** Home shows drafts for all owned horses. The Protocol tab links submissions for the selected horse. */
    public function dashboardLinks(User $user, ?string $horseId, CarbonImmutable $now): array
    {
        $protocols = Protocol::join('protocol_evaluations as evaluation', 'evaluation.protocol_id', '=', 'protocols.id')
            ->where('evaluation.user_id', $user->id)
            ->where(function ($query) use ($horseId) {
                $query->whereNull('evaluation.submitted_at');
                if ($horseId !== null) $query->orWhere('protocols.horse_id', $horseId);
            })
            ->whereHas('horse', fn ($query) => $query->where('owner_id', $user->id)->where('status', 'active'))
            ->with('horse', 'phases.weeks')->orderByDesc('published_at')->orderBy('protocols.id')
            ->get(['protocols.*', 'evaluation.submitted_at']);

        $links = ['evaluationDrafts' => [], 'submittedEvaluations' => []];
        foreach ($protocols as $protocol) {
            $evaluation = $this->evaluationTiming($protocol, $now, (bool) $protocol->submitted_at, ownerMatches: true);
            if (! $evaluation['available']) continue;
            if ($evaluation['submitted']) {
                $links['submittedEvaluations'][] = ['id' => $protocol->id, 'title' => $protocol->title, 'endsOn' => $evaluation['endsOn']];
            } else {
                $links['evaluationDrafts'][] = ['id' => $protocol->id, 'horseId' => $protocol->horse_id,
                    'horseName' => $protocol->horse->name, 'evaluation' => $evaluation + ['discountEligible' => false]];
            }
        }
        return $links;
    }

    public function payload(Protocol $protocol, CarbonImmutable $now): array
    {
        $record = $this->record($protocol);
        $timing = $this->timingFor($protocol, $now, $record);
        if ($this->writtenByAnotherOwner($protocol, $record)) {
            $record = null;
        }
        $version = $this->schemaVersion($record);
        $questions = $version === 1 ? $this->questionsFrom($record) : $this->form($protocol, $record);
        $base = (int) (PlusPage::current()->protocol_price_cents ?? 14700);
        $offerVisible = $version !== 1 && $timing['discountEligible'];
        $discount = $timing['discountEligible'] ? self::FOLLOW_UP_DISCOUNT_PERCENT : 0;
        return $timing + ['protocolId' => $protocol->id, 'horseId' => $protocol->horse_id, 'schemaVersion' => $version,
            'advice' => $this->ownerAdvice($record), 'locked' => (bool) $record?->submitted_at,
            'horseName' => $protocol->horse->name, 'questions' => $version === 1 ? $questions : (object) [], 'form' => $version === 1 ? null : $questions,
            'questionVersion' => $this->questionVersion($questions),
            // An object also when empty, so the app always gets a map.
            'revision' => (int) ($record->revision ?? 0),
            'answers' => (object) ($record ? json_decode($record->answers, true) : []),
            'submittedAt' => $record?->submitted_at,
            'basePriceCents' => $base,
            'priceCents' => (int) round($base * (100 - $discount) / 100),
            'discountPercent' => $discount,
            'durationMonths' => 3, 'photos' => $version === 1 ? [] : $this->photos($protocol),
            'offer' => ! $offerVisible ? null : [
                'content' => app(HealthEvaluationOffer::class)->content(),
                'achieved' => app(HealthEvaluationForm::class)->achievements($questions, json_decode($record->answers, true) ?? []),
                'work' => $this->ownerAdvice($record)['reasons'] ?? []]];
    }

    public function admin(Protocol $protocol): ?array
    {
        $record = DB::table('protocol_evaluations')->where('protocol_id', $protocol->id)->whereNotNull('submitted_at')->first();
        // Stored in UTC without a zone; say so, or the browser reads them as local time.
        $utc = fn (?string $time) => $time ? CarbonImmutable::parse($time, 'UTC')->toIso8601ZuluString() : null;

        if (! $record) {
            return null;
        }
        $questions = json_decode($record->questions, true);
        $answers = json_decode($record->answers, true) ?? [];
        $version = (int) ($record->schema_version ?? 1);
        $form = app(HealthEvaluationForm::class);
        $stored = json_decode($record->advice_reasons ?? 'null', true) ?: [];

        return [...(array) $record, 'horse_id' => $protocol->horse_id, 'schema_version' => $version, 'questions' => $questions, 'answers' => $answers,
            'sections' => $version === 1 ? null : $form->readable($questions, $answers, array_column($this->photos($protocol), 'slot')),
            'photos' => array_map(fn ($p) => ['slot' => $p['slot'], 'url' => '/admin/evaluation-photos/'.$p['id']], $this->photos($protocol)),
            'advice' => $version === 1 ? null : ['computed' => $record->advice_computed, 'final' => $record->advice_final,
                'reasons' => $stored['reasons'] ?? [], 'improvements' => $stored['improvements'] ?? null, 'acute' => (bool) $record->acute_signal,
                'confirmed_at' => $utc($record->advice_confirmed_at), 'visible' => $this->adviceVisible($record)],
            'submitted_at' => $utc($record->submitted_at), 'updated_at' => $utc($record->updated_at), 'created_at' => $utc($record->created_at)];
    }
}
