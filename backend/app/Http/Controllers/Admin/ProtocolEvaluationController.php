<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Horse;
use App\Models\Protocol;
use App\Models\ProtocolEvaluationQuestion;
use App\Support\AuditLogger;
use App\Support\HealthEvaluationOffer;
use App\Support\HealthEvaluationSettings;
use App\Support\PdfDocument;
use App\Support\ProtocolEvaluation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class ProtocolEvaluationController extends Controller
{
    public function index()
    {
        $settings = app(HealthEvaluationSettings::class)->get();

        return Inertia::render('EvaluationQuestions/Index', ['questions' => ProtocolEvaluationQuestion::orderBy('order')->orderBy('id')->get(),
            'settings' => ['auto_advice' => (bool) $settings->auto_advice, 'severity_threshold' => (int) $settings->severity_threshold, 'discount_mails' => (bool) $settings->discount_mails],
            'offer' => app(HealthEvaluationOffer::class)->content()]);
    }

    public function updateOffer(Request $request)
    {
        $request->validate(['offer' => ['required', 'array']]);
        $offer = app(HealthEvaluationOffer::class);
        $before = $offer->content();
        $offer->save($request->input('offer'));
        AuditLogger::log('updated', null, $before, $offer->content(), label: 'Teksten vervolgaanbod');

        return back()->with('success', 'Teksten van het vervolgaanbod opgeslagen.');
    }

    public function updateSettings(Request $request)
    {
        $data = $request->validate(['auto_advice' => ['required', 'boolean'], 'severity_threshold' => ['required', 'integer', 'between:1,10'], 'discount_mails' => ['required', 'boolean']]);
        $settings = app(HealthEvaluationSettings::class);
        $before = (array) $settings->get();
        $settings->update($data);
        AuditLogger::log('updated', null, array_intersect_key($before, $data), $data, label: 'Instellingen gezondheidsevaluatie');

        return back()->with('success', 'Instellingen opgeslagen.');
    }

    /** The therapist confirms or changes the computed advice; the owner sees it from then on. */
    public function advice(Request $request, Horse $horse, Protocol $protocol)
    {
        abort_unless($protocol->horse_id === $horse->id, 404);
        $data = $request->validate(['outcome' => ['required', 'in:stable,follow_up']]);
        DB::transaction(function () use ($protocol, $data, $request) {
            Protocol::whereKey($protocol->id)->lockForUpdate()->firstOrFail();
            $record = DB::table('protocol_evaluations')->where('protocol_id', $protocol->id)->lockForUpdate()->first();
            abort_unless($record?->submitted_at && (int) ($record->schema_version ?? 1) === \App\Support\HealthEvaluationForm::VERSION, 404);
            DB::table('protocol_evaluations')->where('protocol_id', $protocol->id)->update(['advice_final' => $data['outcome'],
                'advice_published_at' => $record->advice_published_at ?? now(),
                'advice_confirmed_at' => now(), 'advice_confirmed_by' => $request->user('admin')?->id, 'updated_at' => $record->updated_at]);
            AuditLogger::log('updated', $protocol, ['advice' => $record->advice_final], ['advice' => $data['outcome']], label: 'Evaluatieadvies '.$protocol->title);
        });

        return back()->with('success', 'Advies bevestigd. De eigenaar ziet het nu in de app.');
    }

    public function store(Request $request)
    {
        $data = $request->validate(['label' => ['required', 'string', 'max:2000'], 'order' => ['required', 'integer', 'between:0,10000']]);
        DB::transaction(function () use ($data) {
            $question = ProtocolEvaluationQuestion::create($data + ['active' => true]);
            AuditLogger::log('created', $question, after: $question->getAttributes(), label: Str::limit($question->label, 250));
        });
        return back()->with('success', 'Evaluatievraag toegevoegd.');
    }

    public function update(Request $request, ProtocolEvaluationQuestion $question)
    {
        $data = $request->validate(['label' => ['required', 'string', 'max:2000'], 'order' => ['required', 'integer', 'between:0,10000'], 'active' => ['required', 'boolean']]);
        return $this->saveQuestion($question, $data);
    }

    public function destroy(ProtocolEvaluationQuestion $question)
    {
        return $this->saveQuestion($question, ['active' => false]);
    }

    private function saveQuestion(ProtocolEvaluationQuestion $question, array $data)
    {
        DB::transaction(function () use ($question, $data) {
            ProtocolEvaluationQuestion::orderBy('id')->lockForUpdate()->get();
            $question->refresh();
            $before = $question->only(['label', 'order', 'active']);
            if (! $data['active'] && ! ProtocolEvaluationQuestion::where('active', true)->whereKeyNot($question->id)->exists()) {
                throw ValidationException::withMessages(['active' => 'Behoud minimaal één actieve evaluatievraag.']);
            }
            $question->update($data);
            AuditLogger::log('updated', $question, $before, $question->only(['label', 'order', 'active']), label: Str::limit($question->label, 250));
        });
        return back()->with('success', 'Evaluatievraag opgeslagen.');
    }

    public function pdf(Horse $horse, Protocol $protocol, ProtocolEvaluation $service)
    {
        abort_unless($protocol->horse_id === $horse->id, 404);
        $evaluation = $service->admin($protocol);
        abort_unless($evaluation, 404, 'Er is nog geen verstuurde evaluatie.');
        $title = ($evaluation['schema_version'] === 1 ? 'Evaluatie van ' : 'Gezondheidsevaluatie van ').$horse->name;
        $meta = $protocol->title.' | Ingediend op '.\Carbon\Carbon::parse($evaluation['submitted_at'])->timezone('Europe/Amsterdam')->format('d-m-Y');
        $html = view('intake.evaluation-pdf', ['title' => $title, 'meta' => $meta, 'questions' => $evaluation['questions'], 'answers' => $evaluation['answers'],
            'sections' => $evaluation['sections'], 'advice' => $evaluation['advice']])->render();

        return PdfDocument::download(PdfDocument::render($html), 'EquiBoost_evaluatie_'.Str::slug($horse->name).'_'.$protocol->id.'.pdf');
    }
}
