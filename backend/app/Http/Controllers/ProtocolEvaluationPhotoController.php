<?php

namespace App\Http\Controllers;

use App\Models\Protocol;
use App\Rules\IntakePhotoDimensions;
use App\Support\HealthEvaluationForm;
use App\Support\HealthEvaluationPhotos;
use App\Support\ProtocolEvaluation;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Photos of the health evaluation: one per slot, uploaded by the owner while the evaluation can still be changed. */
class ProtocolEvaluationPhotoController extends Controller
{
    public function store(Request $request, Protocol $protocol, ProtocolEvaluation $service)
    {
        $owner = $request->attributes->get('powersync_user_id');
        abort_unless($protocol->horse->owner_id === $owner && $protocol->horse->status === 'active', 404);
        $data = $request->validate(['slot' => ['required', 'in:'.implode(',', array_keys(HealthEvaluationForm::PHOTO_SLOTS))],
            'file' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:15360', new IntakePhotoDimensions]]);
        $file = $request->file('file');
        $path = null;
        try {
            DB::transaction(function () use ($protocol, $service, $owner, $data, $file, &$path) {
                // Serialize photo changes with submission and any deletion that cascades to these rows.
                $protocol = Protocol::whereKey($protocol->id)->lockForUpdate()->firstOrFail();
                abort_unless($protocol->horse->owner_id === $owner && $protocol->horse->status === 'active', 404);
                $record = $service->record($protocol);
                $timing = $service->timingFor($protocol, CarbonImmutable::now(), $record);
                abort_if($timing['closed'], 410, 'De inzendtermijn voor deze evaluatie is verstreken.');
                abort_unless($timing['acceptingAnswers'], 422, 'De evaluatie staat niet open.');
                abort_if($service->adviceVisible($record), 423, 'Je gezondheidsevaluatie is al beoordeeld en kan niet meer worden gewijzigd.');

                $path = $file->store('evaluation/'.$protocol->id, 'local');
                if ($path === false) {
                    throw new \RuntimeException('Could not store health evaluation photo.');
                }
                $slot = DB::table('protocol_evaluation_photos')->where('protocol_id', $protocol->id)->where('slot', $data['slot']);
                $old = (clone $slot)->value('path');
                $id = (string) Str::uuid();
                $slot->delete();
                DB::table('protocol_evaluation_photos')->insert(['id' => $id, 'protocol_id' => $protocol->id, 'slot' => $data['slot'], 'path' => $path,
                    'name' => mb_substr(basename($file->getClientOriginalName()), 0, 255), 'mime' => $file->getMimeType(), 'created_at' => now(), 'updated_at' => now()]);
                if ($old) {
                    HealthEvaluationPhotos::deleteAfterCommit([$old]);
                }
            });
        } catch (\Throwable $error) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $error;
        }

        return response()->json(['photos' => $service->photos($protocol)], 201);
    }

    public function show(Request $request, string $photo)
    {
        $row = DB::table('protocol_evaluation_photos')->where('id', $photo)->first();
        abort_unless($row, 404);
        $protocol = Protocol::findOrFail($row->protocol_id);
        // The owner who wrote the evaluation, while they still own the horse.
        abort_unless($protocol->horse->owner_id === $request->attributes->get('powersync_user_id'), 404);

        return $this->file($row);
    }

    public function admin(string $photo)
    {
        $row = DB::table('protocol_evaluation_photos')->where('id', $photo)->first();
        abort_unless($row, 404);

        return $this->file($row);
    }

    private function file(object $row)
    {
        abort_unless(Storage::disk('local')->exists($row->path), 404);

        return Storage::disk('local')->response($row->path, $row->name, ['Content-Type' => $row->mime, 'Cache-Control' => 'private, max-age=86400']);
    }
}
