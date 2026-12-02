<?php

namespace App\Http\Controllers;

use App\Models\Horse;
use App\Models\Protocol;
use App\Support\HorseDashboard;
use App\Support\ProtocolEvaluation;
use App\Support\ProtocolPhaseAvailability;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/** "Eerdere trajecten": the EquiBoost plans of a horse with a short summary, and the advice of an earlier plan to read back. */
class HorseTrajectoryController extends Controller
{
    private function owned(Request $request, Horse $horse): void
    {
        abort_unless($horse->owner_id === $request->attributes->get('powersync_user_id') && $horse->status === 'active', 404);
    }

    public function index(Request $request, Horse $horse, ProtocolEvaluation $evaluations)
    {
        $this->owned($request, $horse);
        $now = $this->ownerTime($request);
        $availability = app(ProtocolPhaseAvailability::class);
        $current = $horse->protocols()->shownToOwner($now, true)->first();
        $plans = $horse->protocols()->whereIn('status', ['active', 'paused', 'completed'])->whereNotNull('published_at')->where('published_at', '<=', $now)
            ->with('phases.weeks', 'phases.supplements')->orderBy('published_at')->orderBy('id')->get();
        $list = $plans->values()->map(function (Protocol $protocol, int $index) use ($evaluations, $now, $current, $availability) {
            $record = $evaluations->record($protocol);
            $mine = $record && ! $evaluations->writtenByAnotherOwner($protocol, $record);
            $timing = $evaluations->timingFor($protocol, $now, $mine ? $record : null);
            $asOf = $availability->ownerHistoryTime($protocol, $now);

            return ['id' => $protocol->id, 'number' => $index + 1, 'title' => $protocol->title,
                'startedOn' => $protocol->started_at?->toDateString(), 'endsOn' => $timing['endsOn'],
                'current' => $current?->id === $protocol->id && $protocol->status !== 'completed',
                'evaluationSubmitted' => (bool) ($mine && $record->submitted_at),
                'advice' => $mine ? ($evaluations->ownerAdvice($record)['outcome'] ?? null) : null,
                'phases' => $protocol->phases->map(fn ($phase) => ['title' => $phase->title,
                    'weeks' => $phase->weeks->pluck('protocol_week_number')->filter()->sort()->values()->pipe(fn ($w) => $w->isEmpty() ? null : ['from' => $w->first(), 'to' => $w->last()]),
                    'products' => $asOf && $availability->forPhase($protocol, $phase, $asOf)['accessible']
                        ? $phase->supplements->pluck('name')->filter()->unique()->values()->all() : []])->values()->all()];
        });

        // Newest first: the plan running now on top.
        return response()->json(['horse' => ['id' => $horse->id, 'name' => $horse->name], 'trajectories' => $list->reverse()->values()])
            ->header('Cache-Control', 'private, no-store');
    }

    /** The nutrition and care advice of one of the horse's plans, as it was. */
    public function advice(Request $request, Protocol $protocol, HorseDashboard $dashboard)
    {
        $now = $this->ownerTime($request);
        $protocol = Protocol::whereKey($protocol->id)->visibleToOwner($now, true)->firstOrFail();
        $this->owned($request, $protocol->horse);

        return response()->json(['protocol' => $dashboard->ownerAdvice($protocol, $now)])->header('Cache-Control', 'private, no-store');
    }

    private function ownerTime(Request $request): CarbonImmutable
    {
        $data = $request->validate(['timezone' => ['sometimes', 'timezone']]);

        return CarbonImmutable::now($data['timezone'] ?? config('app.timezone'));
    }
}
