<?php

namespace App\Http\Controllers;

use App\Models\Horse;
use App\Models\Protocol;
use App\Support\HorseDashboard;
use App\Support\ProtocolEvaluation;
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
        $now = CarbonImmutable::now();
        $current = $horse->protocols()->shownToOwner($now, true)->first();
        $plans = $horse->protocols()->whereIn('status', ['active', 'paused', 'completed'])->whereNotNull('published_at')->where('published_at', '<=', $now)
            ->with('phases.weeks', 'phases.supplements')->orderBy('published_at')->orderBy('id')->get();
        $list = $plans->values()->map(function (Protocol $protocol, int $index) use ($evaluations, $now, $current) {
            $record = $evaluations->record($protocol);
            $mine = $record && ! $evaluations->writtenByAnotherOwner($protocol, $record);
            $timing = $evaluations->timingFor($protocol, $now, $mine ? $record : null);

            return ['id' => $protocol->id, 'number' => $index + 1, 'title' => $protocol->title,
                'startedOn' => $protocol->started_at?->toDateString(), 'endsOn' => $timing['endsOn'],
                'current' => $current?->id === $protocol->id && $protocol->status !== 'completed',
                'evaluationSubmitted' => (bool) ($mine && $record->submitted_at),
                'advice' => $mine ? ($evaluations->ownerAdvice($record)['outcome'] ?? null) : null,
                'phases' => $protocol->phases->map(fn ($phase) => ['title' => $phase->title,
                    'weeks' => $phase->weeks->pluck('protocol_week_number')->filter()->sort()->values()->pipe(fn ($w) => $w->isEmpty() ? null : ['from' => $w->first(), 'to' => $w->last()]),
                    'products' => $phase->supplements->pluck('name')->filter()->unique()->values()->all()])->values()->all()];
        });

        // Newest first: the plan running now on top.
        return response()->json(['horse' => ['id' => $horse->id, 'name' => $horse->name], 'trajectories' => $list->reverse()->values()])
            ->header('Cache-Control', 'private, no-store');
    }

    /** The nutrition and care advice of one of the horse's plans, as it was. */
    public function advice(Request $request, Protocol $protocol, HorseDashboard $dashboard)
    {
        $this->owned($request, $protocol->horse);
        abort_unless($protocol->published_at && in_array($protocol->status, ['active', 'paused', 'completed'], true), 404);

        return response()->json(['protocol' => $dashboard->protocol($protocol, CarbonImmutable::now(), preview: true)])->header('Cache-Control', 'private, no-store');
    }
}
