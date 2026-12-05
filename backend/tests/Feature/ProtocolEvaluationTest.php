<?php

namespace Tests\Feature;

use App\Http\Middleware\AuthenticatePowerSyncJwt;
use App\Mail\HealthEvaluationMail;
use App\Models\Horse;
use App\Models\IntakeAnswer;
use App\Models\IntakeAttachment;
use App\Models\PlusPage;
use App\Models\Protocol;
use App\Models\User;
use App\Support\HealthEvaluationReminders;
use App\Support\HealthEvaluationSettings;
use App\Support\ProtocolEvaluation;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProtocolEvaluationTest extends TestCase
{
    use RefreshDatabase;

    private function plan(array $intake = ['hulpvraag' => 'Mestwater bij de overgang naar de weide. Ook gevoelig bij het aansingelen.', 'cijfer-ernst-klacht' => '7']): Protocol
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-18 12:00:00', 'Europe/Amsterdam'));
        $owner = User::factory()->create(['name' => 'Sanne de Vries']);
        $horse = Horse::create(['owner_id' => $owner->id, 'name' => 'Moos', 'status' => 'active']);
        // Last day: December 2. Evaluation opens November 18; discount ends December 9.
        $protocol = $horse->protocols()->create(['title' => 'Plan', 'status' => 'active',
            'total_weeks' => 10, 'started_at' => '2026-09-24', 'published_at' => '2026-09-23 12:00:00']);
        foreach ($intake as $field => $value) {
            IntakeAnswer::create(['response_id' => $protocol->intake_booking_id, 'section_id' => 'klacht', 'field_id' => $field, 'value' => json_encode($value)]);
        }

        return $protocol->fresh();
    }

    private function owner(string $id): void
    {
        $this->app->bind(AuthenticatePowerSyncJwt::class, fn () => new class($id) {
            public function __construct(private string $id) {}
            public function handle($request, $next) { $request->attributes->set('powersync_user_id', $this->id); return $next($request); }
        });
    }

    private function url(Protocol $protocol): string
    {
        return '/api/protocols/'.$protocol->id.'/evaluation';
    }

    /** A complete set of answers for a horse that is doing well; $changes adjust it. */
    private function answers(array $form, array $changes = []): array
    {
        $acute = collect($form['steps'])->flatMap(fn ($s) => $s['questions'] ?? [])->firstWhere('id', 'acute');
        $answers = ['general' => 'Enigszins verbeterd', 'general_why' => 'Hij is rustiger.', 'new_complaint' => 'Nee',
            'parts' => array_fill_keys(['energy', 'comfort', 'mobility', 'capacity', 'mood', 'stress', 'social', 'rest'], 'Onveranderd'),
            'priority' => 'Stabiel blijven.', 'comply_herbs' => 'Volledig', 'comply_nutrition' => 'Grotendeels', 'comply_care' => 'Volledig',
            'herb_notes' => 'Nee', 'changes' => ['Geen van deze'], 'acute' => [$acute['none']]];
        foreach ($form['complaints'] as $complaint) {
            $k = $complaint['key'];
            $answers += ["{$k}_present" => 'Nee', "{$k}_vs_start" => 'Volledig verdwenen', "{$k}_course" => 'Verdwenen en niet meer teruggekeerd', "{$k}_moments" => 'Nee'];
        }

        return array_merge($answers, $changes);
    }

    /** Uploads the required photos (and, when asked, the complaint photo). */
    private function photos(Protocol $protocol, array $slots = ['links', 'rechts', 'voor', 'achter'])
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        foreach ($slots as $slot) {
            $this->post($this->url($protocol).'/photos', ['slot' => $slot, 'file' => \Illuminate\Http\UploadedFile::fake()->image($slot.'.jpg', 800, 600)], ['Accept' => 'application/json'])->assertCreated();
        }
    }

    private function submit(Protocol $protocol, array $changes = [], bool $submit = true)
    {
        if ($submit && ! DB::table('protocol_evaluation_photos')->where('protocol_id', $protocol->id)->exists()) {
            $this->photos($protocol);
        }
        $offer = $this->getJson($this->url($protocol))->assertOk()->json();

        return $this->postJson($this->url($protocol), ['answers' => $this->answers($offer['form'], $changes), 'submit' => $submit,
            'revision' => $offer['revision'], 'question_version' => $offer['questionVersion']]);
    }

    private function admin(): void
    {
        $admin = \App\Models\AdminUser::create(['name' => 'Admin', 'email' => 'evaluation-admin@example.com', 'password' => 'password', 'role' => 'admin', 'active' => true]);
        $this->actingAs($admin, 'admin');
    }

    public function test_the_form_asks_about_the_complaints_from_the_intake(): void
    {
        $protocol = $this->plan(['hulpvraag' => 'Mestwater.', 'cijfer-ernst-klacht' => '7', 'heeft-subklacht' => 'Ja', 'subklacht' => 'Jeuk in de zomer.', 'cijfer-ernst-klacht2' => '5']);
        $this->owner($protocol->horse->owner_id);
        $form = $this->getJson($this->url($protocol))->assertOk()->assertJsonPath('schemaVersion', 2)->json('form');
        $this->assertSame([['main', 'Mestwater.', 7], ['sub', 'Jeuk in de zomer.', 5]], array_map(fn ($c) => [$c['key'], $c['text'], $c['startSeverity']], $form['complaints']));
        $this->assertContains('complaint_sub', array_column($form['steps'], 'id'));

        // "Nee" to a second complaint leaves out a text typed before that question existed.
        $other = $this->plan(['hulpvraag' => 'Hoefproblemen.', 'heeft-subklacht' => 'Nee', 'subklacht' => 'Oude tekst']);
        $this->owner($other->horse->owner_id);
        $form = $this->getJson($this->url($other))->assertOk()->json('form');
        $this->assertSame(['main'], array_column($form['complaints'], 'key'));
        $this->assertNull($form['complaints'][0]['startSeverity'], 'Intakes from before the severity question have no start score');
    }

    public function test_a_draft_may_be_incomplete_but_a_submission_needs_every_visible_question(): void
    {
        $protocol = $this->plan();
        $this->owner($protocol->horse->owner_id);
        $offer = $this->getJson($this->url($protocol))->json();
        $this->postJson($this->url($protocol), ['answers' => ['general' => 'Onveranderd'], 'submit' => false, 'question_version' => $offer['questionVersion']])
            ->assertOk()->assertJsonPath('submittedAt', null)->assertJsonPath('answers.general', 'Onveranderd');
        $this->assertNull(app(ProtocolEvaluation::class)->admin($protocol), 'Drafts are not shown to the therapist');
        // A complaint that is still there also needs how often, how severe and its impact.
        $this->submit($protocol, ['main_present' => 'Ja'])->assertUnprocessable()->assertJsonValidationErrors(['answers.main_freq', 'answers.main_severity', 'answers.main_impact']);
        // A follow-up appears only after its trigger, and every chosen change needs a short explanation.
        $this->submit($protocol, ['herb_notes' => 'Weet ik niet zeker', 'changes' => ['Ander hooi of voer']])->assertUnprocessable()
            ->assertJsonValidationErrors(['answers.herb_notes_text', 'answers.changes_details']);
        $this->submit($protocol, ['parts' => ['energy' => 'Verbeterd']])->assertUnprocessable()->assertJsonValidationErrors(['answers.parts']);
        $this->submit($protocol, ['general' => 'Heel goed'])->assertUnprocessable()->assertJsonValidationErrors(['answers.general']);
        $this->submit($protocol, ['main_present' => 'Nee', 'main_severity' => 9, 'new_description' => 'Niet gevraagd'])->assertOk();
        $answers = $this->getJson($this->url($protocol))->json('answers');
        $this->assertArrayNotHasKey('main_severity', $answers, 'Answers to hidden questions are not kept');
        $this->assertArrayNotHasKey('new_description', $answers);
    }

    public function test_the_advice_follows_the_answers(): void
    {
        $protocol = $this->plan();
        $this->owner($protocol->horse->owner_id);
        $this->submit($protocol)->assertOk();
        $this->assertSame('stable', app(ProtocolEvaluation::class)->admin($protocol)['advice']['computed']);

        foreach ([
            'a complaint scoring the threshold' => ['main_present' => 'Af en toe', 'main_freq' => 'Enkele keren per maand', 'main_severity' => 4, 'main_impact' => 'Nauwelijks', 'main_vs_start' => 'Sterk verminderd'],
            'an unchanged complaint' => ['main_present' => 'Ja', 'main_freq' => 'Dagelijks', 'main_severity' => 2, 'main_impact' => 'Niet', 'main_vs_start' => 'Onveranderd'],
            'a new complaint' => ['new_complaint' => 'Ja', 'new_description' => 'Hoest bij het voeren.', 'new_since' => '2 tot 6 weken', 'new_freq' => 'Dagelijks', 'new_severity' => 3, 'new_impact' => 'Enigszins', 'new_moments' => 'Nee'],
            'a worse general health' => ['general' => 'Enigszins verslechterd'],
            'an acute signal' => ['acute' => ['Koorts / verhoging']],
        ] as $case => $changes) {
            $plan = $this->plan();
            $this->owner($plan->horse->owner_id);
            $this->submit($plan, $changes)->assertOk();
            $advice = app(ProtocolEvaluation::class)->admin($plan)['advice'];
            $this->assertSame('follow_up', $advice['computed'], $case);
            $this->assertNotEmpty($advice['reasons'], $case);
        }
        $this->assertTrue($advice['acute']);
        $this->assertStringContainsString('koorts / verhoging', $advice['reasons'][0]);

        // "Moeilijk te beoordelen" alone does not count as worse.
        $plan = $this->plan();
        $this->owner($plan->horse->owner_id);
        $this->submit($plan, ['main_vs_start' => 'Moeilijk te beoordelen'])->assertOk();
        $this->assertSame('stable', app(ProtocolEvaluation::class)->admin($plan)['advice']['computed']);
    }

    public function test_with_automatic_advice_off_the_owner_sees_the_advice_after_the_therapist_confirms_it(): void
    {
        app(HealthEvaluationSettings::class)->update(['auto_advice' => false]);
        $protocol = $this->plan();
        $this->owner($protocol->horse->owner_id);
        $this->submit($protocol, ['main_present' => 'Ja', 'main_freq' => 'Dagelijks', 'main_severity' => 6, 'main_impact' => 'Enigszins', 'main_vs_start' => 'Enigszins verminderd'])->assertOk()
            ->assertJsonPath('advice', null)->assertJsonPath('locked', true);
        $this->submit($protocol)->assertStatus(423);
        $before = DB::table('protocol_evaluation_photos')->where('protocol_id', $protocol->id)->where('slot', 'links')->first();
        $this->post($this->url($protocol).'/photos', ['slot' => 'links', 'file' => UploadedFile::fake()->image('replacement.jpg', 800, 600)],
            ['Accept' => 'application/json'])->assertStatus(423);
        $this->assertDatabaseHas('protocol_evaluation_photos', ['id' => $before->id, 'path' => $before->path]);
        Storage::disk('local')->assertExists($before->path);
        $this->admin();
        $this->get('/admin/horses/'.$protocol->horse_id)->assertOk()->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
            ->component('Horses/Show')->where('evaluations.0.advice.computed', 'follow_up')->where('evaluations.0.advice.visible', false));
        $this->post('/admin/horses/'.$protocol->horse_id.'/evaluations/'.$protocol->id.'/advice', ['outcome' => 'stable'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('audit_logs', ['target_id' => $protocol->id, 'action' => 'updated']);
        $this->getJson($this->url($protocol))->assertOk()->assertJsonPath('advice.outcome', 'stable')->assertJsonPath('advice.reasons', [])->assertJsonPath('locked', true);
        $this->submit($protocol)->assertStatus(423);
        $other = Horse::create(['owner_id' => $protocol->horse->owner_id, 'name' => 'Ander paard', 'status' => 'active']);
        $this->post('/admin/horses/'.$other->id.'/evaluations/'.$protocol->id.'/advice', ['outcome' => 'stable'])->assertNotFound();
    }

    public function test_by_default_the_owner_sees_the_advice_straight_after_sending(): void
    {
        $protocol = $this->plan();
        $this->owner($protocol->horse->owner_id);
        $this->submit($protocol, ['general' => 'Sterk verslechterd', 'parts' => array_fill_keys(['energy', 'comfort', 'mobility', 'capacity', 'mood', 'stress', 'social', 'rest'], 'Verbeterd')])->assertOk()
            ->assertJsonPath('advice.outcome', 'follow_up')
            ->assertJsonPath('advice.reasons.0', 'Je beoordeelt de algemene gezondheid en het welzijn van Moos als sterk verslechterd ten opzichte van de start.')
            ->assertJsonPath('advice.improvements', fn ($text) => str_starts_with($text, 'Je zag verbetering in energie en vitaliteit, lichamelijk comfort'));

        app(HealthEvaluationSettings::class)->update(['auto_advice' => false]);
        $this->getJson($this->url($protocol))->assertOk()->assertJsonPath('advice.outcome', 'follow_up')->assertJsonPath('locked', true);
        $this->submit($protocol)->assertStatus(423);
    }

    public function test_enabling_automatic_advice_releases_waiting_advice_permanently(): void
    {
        $settings = app(HealthEvaluationSettings::class);
        $settings->update(['auto_advice' => false]);
        $protocol = $this->plan();
        $this->owner($protocol->horse->owner_id);
        $this->submit($protocol)->assertOk()->assertJsonPath('advice', null)->assertJsonPath('locked', true);

        $settings->update(['auto_advice' => true]);
        $settings->update(['auto_advice' => false]);
        $this->getJson($this->url($protocol))->assertOk()->assertJsonPath('advice.outcome', 'stable')->assertJsonPath('locked', true);
    }

    public function test_an_evaluation_started_with_the_open_questions_keeps_working(): void
    {
        $protocol = $this->plan();
        $this->owner($protocol->horse->owner_id);
        $key = array_key_first(ProtocolEvaluation::QUESTIONS);
        DB::table('protocol_evaluations')->insert(['protocol_id' => $protocol->id, 'user_id' => $protocol->horse->owner_id, 'schema_version' => 1,
            'answers' => json_encode([$key => 'Oud concept']), 'questions' => json_encode(ProtocolEvaluation::QUESTIONS), 'revision' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $offer = $this->getJson($this->url($protocol))->assertOk()->assertJsonPath('schemaVersion', 1)->assertJsonPath('form', null)->assertJsonPath('answers.'.$key, 'Oud concept')->json();
        $submission = ['answers' => array_fill_keys(array_keys(ProtocolEvaluation::QUESTIONS), 'Antwoord'), 'submit' => true,
            'revision' => 1, 'question_version' => $offer['questionVersion']];
        $this->postJson($this->url($protocol), $submission)->assertOk()->assertJsonPath('locked', true);
        $this->postJson($this->url($protocol), $submission)->assertStatus(423);
        $this->admin();
        $pdf = $this->get('/admin/horses/'.$protocol->horse_id.'/evaluations/'.$protocol->id.'.pdf')->assertOk();
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
    }

    public function test_a_stale_form_or_save_cannot_replace_answers(): void
    {
        $protocol = $this->plan();
        $this->owner($protocol->horse->owner_id);
        $offer = $this->getJson($this->url($protocol))->json();
        $draft = ['question_version' => $offer['questionVersion'], 'revision' => 0, 'submit' => false, 'answers' => ['general_why' => 'Eerste apparaat']];
        $this->postJson($this->url($protocol), $draft)->assertOk()->assertJsonPath('revision', 1);
        $this->postJson($this->url($protocol), [...$draft, 'answers' => ['general_why' => 'Tweede apparaat']])->assertStatus(412);
        $this->postJson($this->url($protocol), [...$draft, 'revision' => 1, 'question_version' => str_repeat('0', 64)])->assertStatus(409);
        $this->getJson($this->url($protocol))->assertOk()->assertJsonPath('answers.general_why', 'Eerste apparaat');
        // The stored form stays, even when the intake changes later.
        IntakeAnswer::where('response_id', $protocol->intake_booking_id)->where('field_id', 'hulpvraag')->update(['value' => json_encode('Iets anders')]);
        $this->getJson($this->url($protocol))->assertOk()->assertJsonPath('form.complaints.0.text', 'Mestwater bij de overgang naar de weide. Ook gevoelig bij het aansingelen.')
            ->assertJsonPath('questionVersion', $offer['questionVersion']);
    }

    public function test_other_users_cannot_read_and_a_new_owner_does_not_see_the_draft(): void
    {
        $protocol = $this->plan();
        $first = $protocol->horse->owner_id;
        $this->owner($first);
        $offer = $this->getJson($this->url($protocol))->json();
        $this->postJson($this->url($protocol), ['answers' => ['general_why' => 'Privéconcept'], 'submit' => false, 'question_version' => $offer['questionVersion']])->assertOk();
        $this->owner(User::factory()->create()->id);
        $this->getJson($this->url($protocol))->assertNotFound();
        $second = User::factory()->create();
        $protocol->horse->update(['owner_id' => $second->id]);
        $this->owner($second->id);
        $this->assertStringNotContainsString('Privéconcept', $this->getJson($this->url($protocol))->assertUnprocessable()->getContent());
        $this->assertDatabaseHas('protocol_evaluations', ['protocol_id' => $protocol->id, 'user_id' => $first, 'submitted_at' => null]);
    }

    public function test_exact_evaluation_and_discount_boundaries_use_the_business_timezone(): void
    {
        $protocol = $this->plan();
        $service = app(ProtocolEvaluation::class);
        $this->assertFalse($service->timing($protocol, CarbonImmutable::parse('2026-11-17 23:59:59', 'Europe/Amsterdam'))['available']);
        $open = $service->timing($protocol, CarbonImmutable::parse('2026-11-18 00:00:00', 'Europe/Amsterdam'));
        $this->assertTrue($open['available']);
        $this->assertSame(14, $open['daysRemaining']);
        $this->assertSame('2026-12-02', $open['endsOn']);
        $this->assertSame('2026-11-18', $open['opensOn']);
        $this->assertSame('2026-12-09', $open['submissionUntil']);
        $this->assertSame($open['submissionUntil'], $open['discountUntil']);
        $this->assertSame('2026-12-09T23:00:00Z', $open['discountExpiresAt']);
        $this->assertTrue($service->timing($protocol, CarbonImmutable::parse('2026-12-09T22:59:59Z'))['acceptingAnswers']);
        $this->assertFalse($service->timing($protocol, CarbonImmutable::parse('2026-12-09T23:00:00Z'))['acceptingAnswers']);

        $protocol->update(['started_at' => '2026-04-25', 'published_at' => '2026-04-24 12:00:00']);
        $summer = $service->timing($protocol, CarbonImmutable::parse('2026-07-10T21:59:59Z'));
        $this->assertSame('2026-07-03', $summer['endsOn']);
        $this->assertSame('2026-07-10', $summer['submissionUntil']);
        $this->assertSame('2026-07-10T22:00:00Z', $summer['discountExpiresAt']);
        $this->assertTrue($summer['acceptingAnswers']);
        $this->assertFalse($service->timing($protocol, CarbonImmutable::parse('2026-07-10T22:00:00Z'))['acceptingAnswers']);
    }

    public function test_a_last_day_submission_can_earn_the_discount_and_stays_readable_after_midnight(): void
    {
        $protocol = $this->plan();
        $unsent = $protocol->horse->protocols()->create(['title' => 'Onverstuurd', 'status' => 'completed',
            'total_weeks' => 10, 'started_at' => '2026-09-24', 'published_at' => '2026-09-23 12:00:00']);
        $this->owner($protocol->horse->owner_id);
        $this->travelTo(CarbonImmutable::parse('2026-12-09 23:59:59', 'Europe/Amsterdam'));
        $this->submit($protocol, ['general' => 'Sterk verslechterd'])->assertOk()
            ->assertJsonPath('acceptingAnswers', true)->assertJsonPath('submitted', true)
            ->assertJsonPath('submissionUntil', '2026-12-09')->assertJsonPath('discountExpiresAt', '2026-12-09T23:00:00Z')
            ->assertJsonPath('discountPercent', 20)->assertJsonPath('advice.outcome', 'follow_up')->assertJsonStructure(['offer' => ['content']]);

        $this->travelTo(CarbonImmutable::parse('2026-12-10 00:00:00', 'Europe/Amsterdam'));
        $sent = $this->getJson($this->url($protocol))->assertOk()->assertJsonPath('acceptingAnswers', false)
            ->assertJsonPath('advice.outcome', 'follow_up')->assertJsonPath('discountPercent', 0)->assertJsonPath('offer', null)->json();
        $this->getJson($this->url($unsent))->assertGone();
        $this->postJson($this->url($protocol), ['submit' => true, 'answers' => $sent['answers'], 'question_version' => $sent['questionVersion']])->assertGone();
        $this->post($this->url($unsent).'/photos', ['slot' => 'links', 'file' => UploadedFile::fake()->image('photo.jpg', 800, 600)],
            ['Accept' => 'application/json'])->assertGone();
        $this->assertDatabaseMissing('protocol_evaluation_photos', ['protocol_id' => $unsent->id]);
    }

    public function test_home_knows_a_sent_evaluation(): void
    {
        $protocol = $this->plan();
        $this->owner($protocol->horse->owner_id);
        $service = app(ProtocolEvaluation::class);
        $this->submit($protocol, [], false)->assertOk();
        $this->assertFalse($service->timing($protocol, CarbonImmutable::now())['submitted'], 'A draft is not sent');
        $this->getJson('/api/horses/'.$protocol->horse_id.'/dashboard')->assertOk()->assertJsonPath('evaluationDrafts.0.id', $protocol->id);
        $this->submit($protocol)->assertOk();
        $this->assertTrue($service->timing($protocol, CarbonImmutable::now())['submitted']);
        $this->getJson('/api/horses/'.$protocol->horse_id.'/dashboard')->assertOk()->assertJsonCount(0, 'evaluationDrafts')->assertJsonPath('submittedEvaluations.0.id', $protocol->id);
    }

    public function test_offer_uses_current_admin_price_and_never_creates_a_purchase_or_protocol(): void
    {
        $protocol = $this->plan();
        PlusPage::current()->update(['protocol_price_cents' => 14700]);
        $this->owner($protocol->horse->owner_id);
        $this->getJson($this->url($protocol))->assertOk()->assertJsonPath('priceCents', 14700)->assertJsonPath('discountPercent', 0);
        $this->submit($protocol, ['general' => 'Sterk verslechterd'])->assertOk()->assertJsonPath('priceCents', 11760)->assertJsonPath('discountPercent', 20);
        $this->assertDatabaseCount('protocols', 1);
        $this->assertSame(0, DB::table('protocol_purchases')->count());
    }

    public function test_admin_sees_readable_answers_exports_a_pdf_and_manages_the_settings(): void
    {
        $protocol = $this->plan();
        $this->owner($protocol->horse->owner_id);
        $this->submit($protocol, ['changes' => ['Ander hooi of voer'], 'changes_details' => ['Ander hooi of voer' => 'Nieuwe partij hooi']])->assertOk();
        $this->admin();
        $this->get('/admin/horses/'.$protocol->horse_id)->assertOk()->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
            ->component('Horses/Show')->where('evaluations.0.sections.1.title', 'Belangrijkste klacht')
            ->where('evaluations.0.sections.1.start', '7 / 10')
            ->where('evaluations.0.sections.4.items.0.value', "Ander hooi of voer: Nieuwe partij hooi"));
        $pdf = $this->get('/admin/horses/'.$protocol->horse_id.'/evaluations/'.$protocol->id.'.pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
        $otherHorse = Horse::create(['owner_id' => $protocol->horse->owner_id, 'name' => 'Ander paard', 'status' => 'active']);
        $this->get('/admin/horses/'.$otherHorse->id.'/evaluations/'.$protocol->id.'.pdf')->assertNotFound();
        $this->get('/admin/evaluation-questions')->assertOk()->assertInertia(fn ($page) => $page->where('settings.auto_advice', true)->where('settings.severity_threshold', 4));
        $this->put('/admin/evaluation-questions/settings', ['auto_advice' => true, 'severity_threshold' => 5, 'discount_mails' => false])->assertSessionHasNoErrors();
        $this->assertSame(5, (int) app(HealthEvaluationSettings::class)->get()->severity_threshold);
        $this->put('/admin/evaluation-questions/settings', ['auto_advice' => true, 'severity_threshold' => 11, 'discount_mails' => false])->assertSessionHasErrors('severity_threshold');
    }

    public function test_reminders_go_out_on_day_zero_five_six_and_seven_until_the_evaluation_is_sent(): void
    {
        Mail::fake();
        $protocol = $this->plan();
        $reminders = app(HealthEvaluationReminders::class);
        $at = fn (string $day, string $time = '10:00') => CarbonImmutable::parse("$day $time", 'Europe/Amsterdam');
        $this->assertSame(0, $reminders->send($protocol, $at('2026-11-18', '07:00')), 'Not before nine in the morning');
        $this->assertSame(1, $reminders->send($protocol, $at('2026-11-18')));
        $this->assertSame(0, $reminders->send($protocol, $at('2026-11-18', '15:00')), 'Each message once');
        $this->assertSame(0, $reminders->send($protocol, $at('2026-11-21')), 'The invitation was already sent');
        $this->assertSame(1, $reminders->send($protocol, $at('2026-11-23')));
        $this->assertSame(1, $reminders->send($protocol, $at('2026-11-24')));
        $this->assertSame(1, $reminders->send($protocol, $at('2026-11-25')));
        Mail::assertSent(HealthEvaluationMail::class, fn ($mail) => $mail->kind === 'open' && $mail->subjectLine() === 'Hoe nu verder met de gezondheid van Moos?'
            && $mail->name === 'Sanne' && $mail->endDate === '2 december');
        foreach (['open', 'reminder_5', 'reminder_6', 'reminder_7'] as $kind) {
            Mail::assertSent(HealthEvaluationMail::class, fn ($mail) => $mail->kind === $kind && $mail->deadline === '9 december'
                && str_contains($mail->pushBody(), '9 december') && str_contains($mail->render(), 'uiterlijk 9 december'));
        }

        $sent = $this->plan();
        $this->owner($sent->horse->owner_id);
        $this->submit($sent)->assertOk();
        $this->assertSame(0, $reminders->send($sent, $at('2026-11-25')), 'No reminder after sending');
    }

    public function test_discount_reminders_only_when_switched_on_and_after_a_visible_follow_up_advice(): void
    {
        Mail::fake();
        app(HealthEvaluationSettings::class)->update(['auto_advice' => false]);
        $protocol = $this->plan();
        $this->owner($protocol->horse->owner_id);
        $this->submit($protocol, ['general' => 'Sterk verslechterd'])->assertOk();
        $reminders = app(HealthEvaluationReminders::class);
        $day5 = CarbonImmutable::parse('2026-12-07 10:00', 'Europe/Amsterdam');
        $protocol->update(['status' => 'completed']);
        $this->assertSame(0, $reminders->send($protocol->fresh(), $day5), 'Switched off by default');
        app(HealthEvaluationSettings::class)->update(['discount_mails' => true]);
        $this->assertSame(0, $reminders->send($protocol->fresh(), $day5), 'Not before the therapist confirmed the advice');
        DB::table('protocol_evaluations')->update(['advice_final' => 'follow_up', 'advice_confirmed_at' => now()]);
        $this->assertSame(1, $reminders->send($protocol->fresh(), $day5));
        Mail::assertSent(HealthEvaluationMail::class, fn ($mail) => $mail->kind === 'discount_5' && $mail->discountUntil === '9 december');
        DB::table('protocol_evaluations')->update(['advice_final' => 'stable']);
        $this->assertSame(0, $reminders->send($protocol->fresh(), $day5->addDay()), 'No discount mails for a stable horse');
    }

    public function test_the_four_photos_are_needed_and_a_new_upload_replaces_the_old_one(): void
    {
        $protocol = $this->plan();
        $this->owner($protocol->horse->owner_id);
        $this->photos($protocol, ['links', 'rechts', 'voor']);
        $offer = $this->getJson($this->url($protocol))->assertOk()->assertJsonCount(3, 'photos')->json();
        $this->postJson($this->url($protocol), ['answers' => $this->answers($offer['form']), 'submit' => true, 'revision' => 0, 'question_version' => $offer['questionVersion']])
            ->assertUnprocessable()->assertJsonValidationErrors(['answers.photos_horse']);
        $this->post($this->url($protocol).'/photos', ['slot' => 'achter', 'file' => \Illuminate\Http\UploadedFile::fake()->image('a.jpg', 800, 600)], ['Accept' => 'application/json'])->assertCreated();
        $first = DB::table('protocol_evaluation_photos')->where('slot', 'achter')->value('id');
        $this->post($this->url($protocol).'/photos', ['slot' => 'achter', 'file' => \Illuminate\Http\UploadedFile::fake()->image('b.jpg', 800, 600)], ['Accept' => 'application/json'])->assertCreated();
        $this->assertSame(1, DB::table('protocol_evaluation_photos')->where('slot', 'achter')->count());
        $this->assertNotSame($first, $photo = DB::table('protocol_evaluation_photos')->where('slot', 'achter')->value('id'));
        $this->post($this->url($protocol).'/photos', ['slot' => 'zijkant', 'file' => \Illuminate\Http\UploadedFile::fake()->image('c.jpg', 800, 600)], ['Accept' => 'application/json'])->assertUnprocessable();
        $this->submit($protocol, ['photos_complaint_caption' => 'Niet gevraagd zonder foto'])->assertOk();
        $this->get('/api/evaluation-photos/'.$photo)->assertOk();
        $this->owner(User::factory()->create()->id);
        $this->get('/api/evaluation-photos/'.$photo)->assertNotFound();
        $this->admin();
        $this->get('/admin/evaluation-photos/'.$photo)->assertOk();
        $this->get('/admin/horses/'.$protocol->horse_id)->assertOk()->assertInertia(fn ($page) => $page->has('evaluations.0.photos', 4)
            ->where('evaluations.0.sections.5.items.0.photos', ['links', 'rechts', 'voor', 'achter']));
    }

    public function test_both_bulk_delete_actions_clean_up_evaluation_photos_and_keep_intake_files_when_requested(): void
    {
        $this->admin();
        foreach (['delete', 'delete_protocol'] as $action) {
            $protocol = $this->plan();
            $this->owner($protocol->horse->owner_id);
            $this->photos($protocol, ['links']);
            $evaluationPath = DB::table('protocol_evaluation_photos')->where('protocol_id', $protocol->id)->value('path');
            $intake = IntakeAttachment::create(['booking_id' => $protocol->intake_booking_id, 'section_key' => 'paard',
                'field_key' => 'foto', 'name' => 'intake.jpg', 'path' => 'intake/'.$protocol->intake_booking_id.'/intake.jpg', 'mime' => 'image/jpeg']);
            Storage::disk('local')->put($intake->path, 'intake photo');
            Storage::disk('local')->assertExists($evaluationPath);

            $this->post('/admin/protocols/bulk', ['action' => $action, 'ids' => [$protocol->id], 'confirmed' => true])
                ->assertRedirect()->assertSessionHasNoErrors();
            $this->assertDatabaseMissing('protocol_evaluation_photos', ['protocol_id' => $protocol->id]);
            Storage::disk('local')->assertMissing($evaluationPath);
            if ($action === 'delete_protocol') {
                $this->assertModelExists($intake);
                Storage::disk('local')->assertExists($intake->path);
            } else {
                $this->assertModelMissing($intake);
                Storage::disk('local')->assertMissing($intake->path);
            }
        }
    }

    public function test_a_follow_up_advice_shows_the_offer_with_at_least_two_reasons_within_the_discount_week(): void
    {
        $protocol = $this->plan();
        $this->owner($protocol->horse->owner_id);
        $this->submit($protocol, ['main_present' => 'Af en toe', 'main_freq' => 'Enkele keren per maand', 'main_severity' => 5, 'main_impact' => 'Nauwelijks',
            'main_vs_start' => 'Sterk verminderd', 'parts' => ['energy' => 'Verbeterd', 'comfort' => 'Onveranderd', 'mobility' => 'Verbeterd', 'capacity' => 'Verbeterd',
                'mood' => 'Verbeterd', 'stress' => 'Wisselend', 'social' => 'Verbeterd', 'rest' => 'Verbeterd']])->assertOk();
        $payload = $this->getJson($this->url($protocol))->assertOk()->assertJsonPath('advice.outcome', 'follow_up')->json();
        $this->assertCount(3, $payload['advice']['reasons']);
        $this->assertSame('Lichamelijk comfort is nog niet verbeterd.', $payload['advice']['reasons'][1]);
        $this->assertSame('Op naar een nóg gezondere [paard]', $payload['offer']['content']['heroTitle']);
        $this->assertSame($payload['advice']['reasons'], $payload['offer']['work']);
        $this->assertStringContainsString('is sterk verminderd', $payload['offer']['achieved'][0]);
        $this->assertStringContainsString('energie en vitaliteit', $payload['offer']['achieved'][1]);
        $this->getJson('/api/horses/'.$protocol->horse_id.'/dashboard')->assertOk()->assertJsonPath('showPlusUpsell', false);

        $this->admin();
        $this->put('/admin/evaluation-questions/offer', ['offer' => [...\App\Support\HealthEvaluationOffer::DEFAULTS, 'heroTitle' => 'Samen verder', 'button' => 'Verleng nu']])->assertSessionHasNoErrors();
        $this->put('/admin/evaluation-questions/offer', ['offer' => [...\App\Support\HealthEvaluationOffer::DEFAULTS, 'button' => '']])->assertSessionHasErrors('offer.button');
        $this->getJson($this->url($protocol))->assertJsonPath('offer.content.heroTitle', 'Samen verder')->assertJsonPath('offer.content.button', 'Verleng nu');

        // After the discount week the offer is gone and the ordinary purchase card returns.
        $protocol->update(['status' => 'completed']);
        $this->travelTo(CarbonImmutable::parse('2026-12-10 10:00', 'Europe/Amsterdam'));
        $this->getJson($this->url($protocol))->assertOk()->assertJsonPath('offer', null);
        $this->getJson('/api/horses/'.$protocol->horse_id.'/dashboard')->assertOk()->assertJsonPath('showPlusUpsell', true);
    }

    public function test_an_unsent_evaluation_closes_a_week_after_the_last_day_and_is_marked_missing(): void
    {
        $protocol = $this->plan();
        $other = $this->plan();
        $this->owner($other->horse->owner_id);
        $this->submit($other)->assertOk();
        $this->travelTo(CarbonImmutable::parse('2026-12-09 23:00', 'Europe/Amsterdam'));
        $service = app(ProtocolEvaluation::class);
        $this->assertTrue($service->timing($protocol, CarbonImmutable::now())['available']);
        $this->assertFalse($service->missing($protocol, CarbonImmutable::now()));
        $this->travelTo(CarbonImmutable::parse('2026-12-10 08:00', 'Europe/Amsterdam'));
        $this->assertFalse($service->timing($protocol, CarbonImmutable::now())['available']);
        $this->assertTrue($service->missing($protocol, CarbonImmutable::now()));
        $this->assertTrue($service->timing($other, CarbonImmutable::now())['available'], 'A sent evaluation stays readable');
        $this->assertFalse($service->missing($other, CarbonImmutable::now()));
        $this->admin();
        $this->get('/admin/horses')->assertOk()->assertInertia(fn ($page) => $page->where('horses.data', fn ($horses) => collect($horses)->firstWhere('id', $protocol->horse_id)['evaluation_missing'] === true
            && collect($horses)->firstWhere('id', $other->horse_id)['evaluation_missing'] === false));
        $this->get('/admin/horses/'.$protocol->horse_id)->assertOk()->assertInertia(fn ($page) => $page->where('missingEvaluations.0.protocol_id', $protocol->id));
    }

    public function test_earlier_trajectories_are_listed_per_horse_with_their_phases_advice_and_old_advice(): void
    {
        $protocol = $this->plan();
        $definition = \App\Models\ProtocolTemplate::create(['name' => 'Sjabloon'])->phases()->create(['name' => 'Opbouw', 'order' => 0]);
        $phase = $protocol->phases()->create(['protocol_template_phase_id' => $definition->id, 'title' => 'Opbouw', 'state' => 'upcoming', 'order' => 0, 'week_start' => 1, 'week_end' => 2]);
        $phase->weeks()->create(['number' => 1, 'protocol_week_number' => 1]);
        $phase->weeks()->create(['number' => 2, 'protocol_week_number' => 2]);
        $phase->supplements()->create(['name' => 'Brandnetel', 'dosage' => '20 g']);
        $this->owner($protocol->horse->owner_id);
        $this->submit($protocol)->assertOk();
        $protocol->update(['status' => 'completed']);
        $next = $protocol->horse->protocols()->create(['title' => 'Vervolg', 'status' => 'active', 'started_at' => '2026-12-05', 'published_at' => now()]);
        $list = $this->getJson('/api/horses/'.$protocol->horse_id.'/trajectories')->assertOk()->json('trajectories');
        $this->assertSame([$next->id, $protocol->id], array_column($list, 'id'));
        $this->assertSame([2, 1], array_column($list, 'number'));
        $this->assertTrue($list[0]['current']);
        $this->assertSame('stable', $list[1]['advice']);
        $this->assertSame([['title' => 'Opbouw', 'weeks' => ['from' => 1, 'to' => 2], 'products' => ['Brandnetel']]], $list[1]['phases']);
        $this->getJson('/api/protocols/'.$protocol->id.'/advice')->assertOk()->assertJsonPath('protocol.id', $protocol->id);
        $this->owner(User::factory()->create()->id);
        $this->getJson('/api/horses/'.$protocol->horse_id.'/trajectories')->assertNotFound();
        $this->getJson('/api/protocols/'.$protocol->id.'/advice')->assertNotFound();
    }

    public function test_trajectory_advice_and_phase_products_follow_the_owner_schedule_and_last_plan_day(): void
    {
        $protocol = $this->plan();
        $template = \App\Models\ProtocolTemplate::create(['name' => 'Traject']);
        foreach (['Opstart' => 1, 'Laatste fase' => 10] as $title => $week) {
            $definition = $template->phases()->create(['name' => $title, 'order' => $week]);
            $phase = $protocol->phases()->create(['protocol_template_phase_id' => $definition->id, 'title' => $title, 'state' => 'upcoming', 'order' => $week]);
            $phase->weeks()->create(['number' => 1, 'protocol_week_number' => $week]);
            $phase->supplements()->create(['name' => 'Product '.$title, 'dosage' => '20 g']);
            $protocol->manualAdviezen()->create(['category' => 'beweging', 'title' => 'Advies '.$title, 'description' => 'Rustig opbouwen.',
                'applies_to' => 'phases', 'sort_order' => $week])->phases()->attach($phase);
        }
        $this->owner($protocol->horse->owner_id);
        $adviceUrl = '/api/protocols/'.$protocol->id.'/advice?timezone=Europe%2FAmsterdam';
        $listUrl = '/api/horses/'.$protocol->horse_id.'/trajectories?timezone=Europe%2FAmsterdam';
        $assertOpenPhase = function () use ($adviceUrl, $listUrl) {
            $this->getJson($adviceUrl)->assertOk()->assertJsonCount(1, 'protocol.movement')
                ->assertJsonPath('protocol.movement.0.title', 'Advies Opstart')->assertJsonMissingPath('protocol.orderItems');
            $this->getJson($listUrl)->assertOk()->assertJsonPath('trajectories.0.phases.0.products', ['Product Opstart'])
                ->assertJsonPath('trajectories.0.phases.1.products', []);
        };
        $assertOpenPhase();
        $protocol->update(['status' => 'paused']);
        $assertOpenPhase();
        $protocol->update(['status' => 'completed']);
        $this->travelTo(CarbonImmutable::parse('2026-11-27 12:00', 'Europe/Amsterdam'));
        $assertOpenPhase();

        // Resume the plan so its clock reaches the last phase's preview, then complete it again.
        $protocol->update(['status' => 'active']);
        $this->travelTo(CarbonImmutable::parse('2026-11-28 12:00', 'Europe/Amsterdam'));
        $protocol->update(['status' => 'completed']);
        $this->getJson($adviceUrl)->assertOk()->assertJsonCount(2, 'protocol.movement');
        $this->getJson($listUrl)->assertOk()->assertJsonPath('trajectories.0.phases.1.products', ['Product Laatste fase']);
    }
}
