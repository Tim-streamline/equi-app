<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Horse;
use App\Support\AuditLogger;
use App\Support\HorseDeletion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class HorseController extends Controller
{
    public function index(Request $request): Response
    {
        $status = $request->input('status') === 'archived' ? 'archived' : 'active';
        $horses = Horse::query()
            ->when($request->string('q')->toString(), fn ($query, $q) => $query
                ->where(fn ($w) => $w->where('name', 'ilike', "%{$q}%")->orWhere('breed', 'ilike', "%{$q}%")->orWhere('stable', 'ilike', "%{$q}%")))
            ->where('status', $status)
            ->with('owner:id,name,email')
            ->withCount(['observations', 'scans', 'shares'])
            ->latest()
            ->paginate(20)
            ->withQueryString()
            ->through(fn (Horse $h) => [
                'id' => $h->id,
                'name' => $h->name,
                'breed' => $h->breed,
                'sex' => $h->sex,
                'age' => $h->age,
                'stable' => $h->stable,
                'status' => $h->status,
                'owner' => $h->owner ? ['id' => $h->owner->id, 'name' => $h->owner->name] : null,
                'observations_count' => $h->observations_count,
                'scans_count' => $h->scans_count,
                'shares_count' => $h->shares_count,
                // The latest plan's evaluation closed without being sent.
                'evaluation_missing' => ($latest = $h->protocols()->whereNotNull('published_at')->latest('published_at')->first())
                    && app(\App\Support\ProtocolEvaluation::class)->missing($latest, \Carbon\CarbonImmutable::now()),
            ]);

        return Inertia::render('Horses/Index', [
            'horses' => $horses,
            'filters' => ['q' => $request->input('q', ''), 'status' => $status],
        ]);
    }

    public function show(Horse $horse): Response
    {
        $horse->load([
            'owner:id,name,email',
            'shares.granteeUser:id,name', 'shares.therapist:id,name',
            'stats',
            'activeProtocol',
            'protocols' => fn ($q) => $q->latest(),
            'observations' => fn ($q) => $q->with('author:id,name')->latest('date')->limit(15),
            'scans' => fn ($q) => $q->latest('scanned_at')->limit(10),
            'timeline' => fn ($q) => $q->latest()->limit(20),
            'intakeBookings.therapist:id,name',
        ]);

        $evaluations = $horse->protocols->map(function ($protocol) {
            $evaluation = app(\App\Support\ProtocolEvaluation::class)->admin($protocol);
            return $evaluation ? $evaluation + ['protocol_title' => $protocol->title, 'horse_id' => $protocol->horse_id] : null;
        })->filter()->values();
        $missing = $horse->protocols->filter(fn ($protocol) => app(\App\Support\ProtocolEvaluation::class)->missing($protocol, \Carbon\CarbonImmutable::now()))
            ->map(fn ($protocol) => ['protocol_id' => $protocol->id, 'protocol_title' => $protocol->title])->values();
        return Inertia::render('Horses/Show', ['horse' => $horse, 'evaluations' => $evaluations, 'missingEvaluations' => $missing]);
    }

    public function update(Request $request, Horse $horse): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'breed' => ['nullable', 'string', 'max:255'],
            'age' => ['nullable', 'integer', 'min:0', 'max:60'],
            'sex' => ['nullable', 'in:merrie,ruin,hengst'],
            'weight_kg' => ['nullable', 'integer', 'min:0', 'max:2000'],
            'stable' => ['nullable', 'string', 'max:255'],
        ]);

        $before = $horse->only(array_keys($data));
        $horse->update($data);
        AuditLogger::updated($horse, $before);

        return back()->with('success', 'Horse updated.');
    }

    public function archive(Horse $horse): RedirectResponse
    {
        return $this->setArchived($horse, true);
    }

    public function restore(Horse $horse): RedirectResponse
    {
        return $this->setArchived($horse, false);
    }

    private function setArchived(Horse $horse, bool $archived): RedirectResponse
    {
        try {
            DB::transaction(function () use ($horse, $archived) {
                \App\Support\LibrarySyncLock::acquire();
                $locked = Horse::query()->lockForUpdate()->findOrFail($horse->id);
                $status = $archived ? 'archived' : 'active';
                if ($locked->status === $status) {
                    return;
                }
                $locked->update([
                    'status' => $status,
                    'archived_at' => $archived ? now() : null,
                    'archived_note' => null,
                ]);
                AuditLogger::log($archived ? 'archive' : 'restore', $locked);
            });
        } catch (Throwable $exception) {
            report($exception);

            return back()->withErrors(['horse_action' => 'Het paard kon niet worden bijgewerkt. Probeer het opnieuw.']);
        }

        return back()->with('success', $archived ? 'Paard gearchiveerd.' : 'Paard hersteld.');
    }

    public function deletionPreview(Horse $horse, HorseDeletion $deletion): JsonResponse
    {
        try {
            return response()->json($deletion->preview($horse));
        } catch (Throwable $exception) {
            report($exception);

            return response()->json(['message' => 'De gekoppelde gegevens konden niet worden gecontroleerd. Probeer het opnieuw.'], 503);
        }
    }

    public function destroy(Request $request, Horse $horse, HorseDeletion $deletion): RedirectResponse
    {
        $request->validate(['confirm_delete' => ['required', 'accepted']]);
        try {
            $deletion->delete($horse);
        } catch (Throwable $exception) {
            report($exception);

            return back()->withErrors(['horse_action' => 'Het paard kon niet worden verwijderd. Er zijn geen gegevens verwijderd. Probeer het opnieuw.']);
        }

        return redirect()->route('admin.horses.index')->with('success', 'Paard definitief verwijderd.');
    }
}
