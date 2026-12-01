<?php

namespace App\Http\Controllers;

use App\Models\Protocol;
use App\Support\HealthEvaluationForm;
use App\Support\HealthEvaluationSettings;
use App\Support\ProtocolEvaluation;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProtocolEvaluationController extends Controller
{
    private function authorizeProtocol(Request $request, Protocol $protocol): void
    {
        abort_unless($protocol->horse->owner_id === $request->attributes->get('powersync_user_id')
            && $protocol->horse->status === 'active', 404);
    }

    public function show(Request $request, Protocol $protocol, ProtocolEvaluation $service)
    {
        $this->authorizeProtocol($request, $protocol);
        $payload = $service->payload($protocol, CarbonImmutable::now());
        abort_if(! $payload['available'] && $payload['closed'], 410, 'De inzendtermijn voor deze evaluatie is verstreken.');
        abort_unless($payload['available'], 422, 'De evaluatie is beschikbaar vanaf twee weken voor het einde van je herstelplan.');
        return response()->json($payload)->header('Cache-Control', 'private, no-store');
    }

    private function ensureOpen(ProtocolEvaluation $service, Protocol $protocol, ?object $record): void
    {
        $timing = $service->timingFor($protocol, CarbonImmutable::now(), $record);
        abort_if($timing['closed'], 410, 'De inzendtermijn voor deze evaluatie is verstreken.');
        abort_unless($timing['acceptingAnswers'], 422, 'De evaluatie staat niet open.');
    }

    public function save(Request $request, Protocol $protocol, ProtocolEvaluation $service)
    {
        $this->authorizeProtocol($request, $protocol);
        $record = $service->record($protocol);
        if ($service->schemaVersion($service->writtenByAnotherOwner($protocol, $record) ? null : $record) === HealthEvaluationForm::VERSION) {
            return $this->saveHealthEvaluation($request, $protocol, $service);
        }
        $questions = $service->questions($protocol);
        abort_unless($questions, 422, 'Er zijn nog geen evaluatievragen ingesteld.');
        // A draft may still be empty; a submission needs every answer (checked per question below).
        $rules = ['submit' => ['required', 'boolean'], 'revision' => ['sometimes', 'integer', 'min:0'], 'question_version' => ['required', 'string', 'size:64'], 'answers' => ['present', 'array']];
        $request->validate($rules);
        // Before the per-question rules: a form opened before the questions changed must get
        // the 'reopen' answer, not a complaint about a question it never showed.
        abort_unless(hash_equals($service->questionVersion($questions), $request->input('question_version')), 409, 'De evaluatievragen zijn aangepast. Heropen het formulier.');
        $rules['answers'] = ['present', 'array:'.implode(',', array_keys($questions))];
        foreach ($questions as $key => $question) $rules['answers.'.$key] = [$request->boolean('submit') ? 'required' : 'nullable', 'string', 'max:5000'];
        $data = $request->validate($rules);
        $payload = DB::transaction(function () use ($protocol, $service, $request, $data) {
            $protocol = Protocol::whereKey($protocol->id)->lockForUpdate()->firstOrFail();
            $this->authorizeProtocol($request, $protocol);
            $old = $service->record($protocol);
            $this->ensureOpen($service, $protocol, $old);
            $questions = $service->questionsFrom($old);
            abort_unless(hash_equals($service->questionVersion($questions), $data['question_version']), 409, 'De evaluatievragen zijn aangepast. Heropen het formulier.');
            $revision = (int) ($old->revision ?? 0);
            abort_if(isset($data['revision']) && (int) $data['revision'] !== $revision, 412, 'Deze evaluatie is intussen op een ander apparaat opgeslagen.');
            abort_if($old?->submitted_at && ! $data['submit'], 422, 'Verstuur wijzigingen opnieuw om je ingestuurde evaluatie bij te werken.');
            DB::table('protocol_evaluations')->updateOrInsert(['protocol_id' => $protocol->id], [
                // timingFor() above refuses another owner's evaluation, so this never changes the author.
                'user_id' => $old?->user_id ?? $request->attributes->get('powersync_user_id'), 'answers' => json_encode((object) $data['answers']),
                'questions' => json_encode($questions), 'revision' => $revision + 1,
                'submitted_at' => $old?->submitted_at ?? ($data['submit'] ? now() : null),
                'created_at' => $old?->created_at ?? now(), 'updated_at' => now(),
            ]);
            return $service->payload($protocol, CarbonImmutable::now());
        });
        return response()->json($payload);
    }

    /** Version 2: the structured health evaluation with its computed advice. */
    private function saveHealthEvaluation(Request $request, Protocol $protocol, ProtocolEvaluation $service)
    {
        $data = $request->validate(['submit' => ['required', 'boolean'], 'revision' => ['sometimes', 'integer', 'min:0'],
            'question_version' => ['required', 'string', 'size:64'], 'answers' => ['present', 'array']]);
        $form = app(HealthEvaluationForm::class);
        $payload = DB::transaction(function () use ($protocol, $service, $request, $data, $form) {
            $protocol = Protocol::whereKey($protocol->id)->lockForUpdate()->firstOrFail();
            $this->authorizeProtocol($request, $protocol);
            $old = $service->record($protocol);
            $this->ensureOpen($service, $protocol, $old);
            $definition = $service->form($protocol, $old);
            abort_unless(hash_equals($service->questionVersion($definition), $data['question_version']), 409, 'De evaluatievragen zijn aangepast. Heropen het formulier.');
            $revision = (int) ($old->revision ?? 0);
            abort_if(isset($data['revision']) && (int) $data['revision'] !== $revision, 412, 'Deze evaluatie is intussen op een ander apparaat opgeslagen.');
            abort_if($old?->submitted_at && ! $data['submit'], 422, 'Verstuur wijzigingen opnieuw om je ingestuurde evaluatie bij te werken.');
            // Once the owner has seen the advice, the answers it is based on stay as they were.
            abort_if($service->adviceVisible($old), 423, 'Je gezondheidsevaluatie is al beoordeeld en kan niet meer worden gewijzigd.');
            $answers = $form->clean($definition, $data['answers'], (bool) $data['submit'], array_column($service->photos($protocol), 'slot'));
            $advice = $data['submit'] ? $form->advice($definition, $answers, (int) app(HealthEvaluationSettings::class)->get()->severity_threshold) : null;
            DB::table('protocol_evaluations')->updateOrInsert(['protocol_id' => $protocol->id], [
                'user_id' => $old?->user_id ?? $request->attributes->get('powersync_user_id'), 'answers' => json_encode((object) $answers, JSON_UNESCAPED_UNICODE),
                'questions' => json_encode($definition, JSON_UNESCAPED_UNICODE), 'schema_version' => HealthEvaluationForm::VERSION, 'revision' => $revision + 1,
                'submitted_at' => $old?->submitted_at ?? ($data['submit'] ? now() : null),
                'advice_computed' => $advice['outcome'] ?? null,
                // reasons: why the rules advise a follow-up (admin); points: two or three of them for the owner.
                'advice_reasons' => $advice ? json_encode(['reasons' => $advice['reasons'], 'improvements' => $advice['improvements'],
                    'points' => $form->workPoints($definition, $answers, $advice['reasons'])], JSON_UNESCAPED_UNICODE) : null,
                'acute_signal' => (bool) ($advice['acute'] ?? false),
                'created_at' => $old?->created_at ?? now(), 'updated_at' => now(),
            ]);

            return $service->payload($protocol, CarbonImmutable::now());
        });

        return response()->json($payload);
    }
}
