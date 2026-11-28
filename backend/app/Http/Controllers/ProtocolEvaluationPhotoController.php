<?php

namespace App\Http\Controllers;

use App\Models\Protocol;
use App\Rules\IntakePhotoDimensions;
use App\Support\HealthEvaluationForm;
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
        $record = $service->record($protocol);
        abort_unless($service->timingFor($protocol, CarbonImmutable::now(), $record)['available'], 422, 'De evaluatie is niet meer open.');
        abort_if($service->adviceVisible($record), 423, 'Je gezondheidsevaluatie is al beoordeeld en kan niet meer worden gewijzigd.');
        $file = $request->file('file');
        $path = $file->store('evaluation/'.$protocol->id, 'local');
        try {
            $photo = DB::transaction(function () use ($protocol, $data, $file, $path) {
                $old = DB::table('protocol_evaluation_photos')->where('protocol_id', $protocol->id)->where('slot', $data['slot'])->lockForUpdate()->first();
                $id = (string) Str::uuid();
                DB::table('protocol_evaluation_photos')->where('protocol_id', $protocol->id)->where('slot', $data['slot'])->delete();
                DB::table('protocol_evaluation_photos')->insert(['id' => $id, 'protocol_id' => $protocol->id, 'slot' => $data['slot'], 'path' => $path,
                    'name' => mb_substr(basename($file->getClientOriginalName()), 0, 255), 'mime' => $file->getMimeType(), 'created_at' => now(), 'updated_at' => now()]);
                if ($old) {
                    DB::afterCommit(fn () => Storage::disk('local')->delete($old->path));
                }

                return $id;
            });
        } catch (\Throwable $error) {
            Storage::disk('local')->delete($path);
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
