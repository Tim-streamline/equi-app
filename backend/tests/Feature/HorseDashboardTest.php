<?php

namespace Tests\Feature;

use App\Http\Middleware\AuthenticatePowerSyncJwt;
use App\Models\BewegingAdvies;
use App\Models\Horse;
use App\Models\LibraryItem;
use App\Models\ManagementAdvies;
use App\Models\Plan;
use App\Models\Protocol;
use App\Models\ProtocolTemplate;
use App\Models\SeasonalTip;
use App\Models\User;
use App\Support\CreditLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class HorseDashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Horse $horse;

    private Protocol $protocol;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 8, 28)->setTime(12, 0));
        $this->owner = User::factory()->create(['name' => 'Test Owner']);
        $this->horse = Horse::create(['owner_id' => $this->owner->id, 'name' => 'Test Horse', 'weight_kg' => 600, 'status' => 'active']);
        $template = ProtocolTemplate::create(['name' => 'Test protocol']);
        $this->protocol = $this->horse->protocols()->create([
            'protocol_template_id' => $template->id, 'title' => 'Personal protocol',
            'status' => 'active', 'published_at' => now()->subDay(), 'started_at' => '2026-08-15',
            // These tests are not about the minimum per week (ProtocolPlanClockTest): every day counts as given.
            'minimum_gifts_from' => '2027-01-01',
            'total_weeks' => 4, 'current_week' => 1,
        ]);
        foreach ([[1, 2], [3, 4]] as $index => [$start, $end]) {
            $definition = $template->phases()->create(['name' => 'Phase '.($index + 1), 'order' => $index]);
            $phase = $this->protocol->phases()->create([
                'protocol_template_phase_id' => $definition->id, 'title' => $definition->name,
                'state' => 'upcoming', 'description' => 'Personal phase purpose', 'order' => $index, 'week_start' => $start, 'week_end' => $end,
            ]);
            $supplement = $phase->supplements()->create(['name' => 'Herb '.($index + 1), 'dosage' => '20 g', 'description' => 'Personal function']);
            foreach (range($start, $end) as $local => $global) {
                $week = $phase->weeks()->create(['number' => $local + 1, 'protocol_week_number' => $global]);
                $supplement->weeks()->create(['protocol_phase_week_id' => $week->id]);
            }
        }
        $ownerId = $this->owner->id;
        $this->app->bind(AuthenticatePowerSyncJwt::class, fn () => new class($ownerId)
        {
            public function __construct(private string $userId) {}

            public function handle($request, $next)
            {
                $request->attributes->set('powersync_user_id', $this->userId);
                // The released app with separate doses does not know read-only plans yet.
                $request->attributes->set('powersync_claims', ['protocol_doses' => 1]
                    + ($request->header('X-Released-App') ? [] : ['read_only_plans' => 1])
                    + ($request->header('X-Released-App') || $request->header('X-Read-Only-Plans-Only') ? [] : ['read_only_doses' => 1]));

                return $next($request);
            }
        });
    }

    private function dayUrl(string $date): string
    {
        return '/api/horses/'.$this->horse->id.'/protocol-day?'.http_build_query([
            'protocol_id' => $this->protocol->id, 'date' => $date, 'timezone' => 'Europe/Amsterdam',
        ]);
    }

    public function test_publication_uses_the_same_instant_in_every_timezone_and_start_uses_the_local_date(): void
    {
        $this->travelTo(now()->setTime(1, 0));
        $url = '/api/horses/'.$this->horse->id;
        $this->protocol->update(['published_at' => now(), 'started_at' => null]);
        $future = LibraryItem::create(['slug' => 'soon', 'title' => 'Soon', 'format' => 'article', 'published_at' => now()->addHour()]);

        foreach (['America/New_York', 'Pacific/Kiritimati'] as $timezone) {
            $dashboard = $this->getJson($url.'/dashboard?timezone='.$timezone)->assertOk()
                ->assertJsonPath('protocol.id', $this->protocol->id);
            $this->assertNotContains($future->id, array_column($dashboard->json('recommendations'), 'id'));
        }
        $this->postJson($url.'/protocol-start', ['protocol_id' => $this->protocol->id, 'timezone' => 'America/New_York',
            'confirmed' => true])->assertOk()->assertJsonPath('protocol.startedAt', '2026-08-27');
        $this->protocol->refresh()->update(['status' => 'paused']);
        $this->horse->protocols()->create(['title' => 'Future paused plan', 'status' => 'paused', 'published_at' => now()->addHour()]);
        foreach (['America/New_York', 'Pacific/Kiritimati'] as $timezone) {
            $this->getJson($url.'/dashboard?timezone='.$timezone)->assertOk()->assertJsonPath('protocol.id', $this->protocol->id);
        }
    }

    public function test_published_unstarted_protocol_has_preparation_and_order_list_without_active_days_or_phases(): void
    {
        $this->protocol->update(['started_at' => null]);
        $data = $this->getJson('/api/horses/'.$this->horse->id.'/dashboard?timezone=Europe/Amsterdam')
            ->assertOk()->assertJsonPath('protocol.preparing', true)
            ->assertJsonPath('protocol.startedAt', null)->assertJsonPath('protocol.currentDay', 0)
            ->assertJsonPath('protocol.currentWeek', 0)->assertJsonPath('protocol.today.total', 0)
            ->assertJsonPath('protocol.todayLabel', 'Je protocol staat klaar')->json('protocol');
        $this->assertCount(2, $data['orderItems']);
        $this->assertSame([], $data['notifications']);
        foreach ($data['phases'] as $phase) {
            $this->assertSame('Nog niet gestart', $phase['statusLabel']);
            $this->assertNull($phase['currentPhaseWeek']);
            $this->assertNull($phase['startsAt']);
            $this->assertNull($phase['availableAt']);
        }
        $this->assertFalse(collect($data['calendar']['cells'])->filter()->contains('isToday', true));
        $this->assertDatabaseCount('protocol_day_snapshots', 0);
    }

    public function test_owner_explicitly_starts_on_the_local_date_and_retries_do_not_move_day_one(): void
    {
        $this->protocol->update(['started_at' => null]);
        $url = '/api/horses/'.$this->horse->id.'/protocol-start';
        $body = ['protocol_id' => $this->protocol->id, 'timezone' => 'Europe/Amsterdam'];
        $this->postJson($url, $body)->assertUnprocessable();
        $this->assertNull($this->protocol->fresh()->started_at);
        $this->postJson($url, $body + ['confirmed' => true])->assertOk()
            ->assertJsonPath('protocol.preparing', false)->assertJsonPath('protocol.startedAt', '2026-08-28')
            ->assertJsonPath('protocol.currentDay', 1)->assertJsonPath('protocol.currentWeek', 1)
            ->assertJsonPath('protocol.phases.0.currentPhaseWeek', 1);
        $protocol = $this->protocol->fresh();
        $phases = $protocol->phases;
        $this->assertSame('active', $phases[0]->state);
        $this->assertSame('Actief · wk 1–2', $phases[0]->chip_label);
        $this->assertSame('upcoming', $phases[1]->state);
        $this->assertSame($phases[0]->id, $protocol->currentPhase->id);
        $this->assertSame('Week 1 van 4 · Phase 1 actief', $protocol->subtitle_protocol);
        $this->assertSame('augustus 2026', $protocol->subtitle_calendar);
        $this->travel(2)->days();
        $this->postJson($url, $body + ['confirmed' => true])->assertOk()
            ->assertJsonPath('protocol.startedAt', '2026-08-28')->assertJsonPath('protocol.currentDay', 3);
    }

    public function test_start_retry_repairs_stale_persisted_phase_labels_without_restarting_the_plan(): void
    {
        $this->protocol->phases()->update(['state' => 'upcoming', 'chip_label' => 'Vanaf wk 1']);
        $this->protocol->update(['subtitle_protocol' => 'Week 0 van 4', 'subtitle_calendar' => null]);
        // The existing start date is August 15; today is August 28, in week 2.
        $this->postJson('/api/horses/'.$this->horse->id.'/protocol-start', [
            'protocol_id' => $this->protocol->id, 'confirmed' => true, 'timezone' => 'Europe/Amsterdam',
        ])->assertOk()->assertJsonPath('protocol.startedAt', '2026-08-15');
        $protocol = $this->protocol->fresh();
        $this->assertSame(2, $protocol->current_week);
        $this->assertSame('active', $protocol->phases[0]->state);
        $this->assertSame('Week 2 van 4 · Phase 1 actief', $protocol->subtitle_protocol);
        $this->assertNotNull($protocol->currentPhase);
    }

    public function test_other_owners_and_unpublished_protocols_cannot_start(): void
    {
        $this->protocol->update(['started_at' => null, 'published_at' => null]);
        $url = '/api/horses/'.$this->horse->id.'/protocol-start';
        $body = ['protocol_id' => $this->protocol->id, 'confirmed' => true];
        $this->postJson($url, $body)->assertNotFound();
        $other = Horse::create(['owner_id' => User::factory()->create()->id, 'name' => 'Other', 'status' => 'active']);
        $this->postJson('/api/horses/'.$other->id.'/protocol-start', $body)->assertNotFound();
        $this->assertNull($this->protocol->fresh()->started_at);
    }

    public function test_offline_doses_on_completion_day_sync_and_an_obsolete_tick_does_not_block_other_work(): void
    {
        $item = $this->protocol->phases()->first()->supplements()->first();
        $this->protocol->update(['status' => 'completed']);
        $this->travel(1)->days();
        $valid = $this->intakeOperation($item->id, '2026-08-28', 1);
        $stale = $this->intakeOperation($item->id, '2026-08-29', 1);
        $this->postJson('/api/sync/upload', ['operations' => [$valid, $stale]])->assertOk()->assertJson(['applied' => 1, 'skipped' => 1]);
        $this->postJson('/api/sync/upload', ['operations' => [
            ['op' => 'PATCH', 'type' => 'protocol_supplement_intakes', 'id' => $stale['id'], 'data' => ['done' => false]],
            ['op' => 'PATCH', 'type' => 'horses', 'id' => $this->horse->id, 'data' => ['name' => 'Offline wijziging']],
        ]])->assertOk()->assertJson(['applied' => 1, 'skipped' => 1]);
        $this->assertSame('Offline wijziging', $this->horse->fresh()->name);
        $this->getJson($this->dayUrl('2026-08-28'))->assertOk()->assertJsonPath('items.0.done', true)->assertJsonPath('editable', false);
        $this->assertDatabaseMissing('protocol_supplement_intakes', ['id' => $stale['id']]);
    }

    public function test_permanently_ineligible_offline_doses_allow_the_following_write_to_sync(): void
    {
        $item = $this->protocol->phases()->first()->supplements()->first();
        $futureItem = $this->protocol->phases()->reorder('order', 'desc')->first()->supplements()->first();
        $cases = [
            ['active', now(), $item->id, '2026-08-20'],
            ['draft', now(), $item->id, '2026-08-28'],
            ['active', null, $item->id, '2026-08-28'],
            ['completed', now(), $futureItem->id, '2026-08-28'],
            ['active', now(), (string) Str::uuid(), '2026-08-28'],
        ];
        foreach ($cases as $index => [$status, $published, $id, $date]) {
            $this->protocol->update(['status' => $status, 'published_at' => $published]);
            $dose = $this->intakeOperation($id, $date, 1);
            $this->postJson('/api/sync/upload', ['operations' => [$dose,
                ['op' => 'PATCH', 'type' => 'horses', 'id' => $this->horse->id, 'data' => ['name' => 'Naam '.$index]],
            ]])->assertOk()->assertJson(['applied' => 1, 'skipped' => 1]);
            $this->assertSame('Naam '.$index, $this->horse->fresh()->name);
            $this->assertDatabaseMissing('protocol_supplement_intakes', ['id' => $dose['id']]);
        }
    }

    public function test_older_read_only_plan_build_cannot_offer_to_edit_a_recorded_only_or_completed_dose(): void
    {
        $item = $this->protocol->phases()->first()->supplements()->first();
        $old = ['X-Read-Only-Plans-Only' => '1'];
        foreach (['2026-08-27', '2026-08-28'] as $date) {
            $this->postJson('/api/sync/upload', ['operations' => [$this->intakeOperation($item->id, $date, 2)]])->assertOk();
        }
        $this->getJson($this->dayUrl('2026-08-27'))->assertJsonCount(2, 'items');
        $this->getJson($this->dayUrl('2026-08-27'), $old)->assertOk()->assertJsonCount(1, 'items');
        $url = '/api/horses/'.$this->horse->id.'/dashboard';
        $this->getJson($url, $old)->assertOk()->assertJsonCount(1, 'protocol.today.items');
        $this->protocol->update(['status' => 'completed']);
        $this->getJson($url, $old)->assertOk()->assertJsonPath('protocol.completed', true)->assertJsonCount(0, 'protocol.today.items');
        $this->getJson($url)->assertOk()->assertJsonCount(2, 'protocol.today.items');
    }

    public function test_a_paused_plans_offline_dose_is_acknowledged_without_blocking_other_changes(): void
    {
        $item = $this->protocol->phases()->first()->supplements()->first();
        $this->protocol->update(['status' => 'paused']);
        $dose = $this->intakeOperation($item->id, '2026-08-28', 1);
        $batch = ['operations' => [$dose,
            ['op' => 'PATCH', 'type' => 'horses', 'id' => $this->horse->id, 'data' => ['name' => 'Nieuwe naam']],
        ]];
        foreach ([1, 2] as $attempt) {
            $this->postJson('/api/sync/upload', $batch)->assertOk()->assertJson(['applied' => 1, 'skipped' => 1]);
        }
        $this->assertSame('Nieuwe naam', $this->horse->fresh()->name);
        $this->assertDatabaseMissing('protocol_supplement_intakes', ['id' => $dose['id']]);
    }

    public function test_pre_pause_uploads_survive_retries_but_only_for_scheduled_doses_outside_pauses(): void
    {
        $this->protocol->update(['started_at' => '2026-08-27']);
        $this->travelTo(now()->addDays(2));
        [$item] = $this->twiceDailyCatalogItem();
        $this->protocol->update(['status' => 'paused']);
        $dose = $this->intakeOperation($item->id, '2026-08-29', 2);
        $legacy = $this->intakeOperation($item->id, '2026-08-28', 1);
        unset($legacy['data']['administration']);
        $invalid = $this->intakeOperation($item->id, '2026-08-29', 3);
        $expired = $this->intakeOperation($item->id, '2026-08-20', 1);
        foreach ([1, 2] as $attempt) {
            $this->postJson('/api/sync/upload', ['operations' => [$dose, $legacy, $invalid, $expired]])
                ->assertOk()->assertJson(['applied' => 2, 'skipped' => 2]);
        }
        $this->assertDatabaseHas('protocol_supplement_intakes', ['id' => $dose['id'], 'done' => true]);
        $this->assertDatabaseMissing('protocol_supplement_intakes', ['id' => $invalid['id']]);
        foreach ([1, 2] as $administration) {
            $this->assertDatabaseHas('protocol_supplement_intakes', ['protocol_phase_supplement_id' => $item->id,
                'date' => '2026-08-28', 'administration' => $administration, 'day_done' => true]);
        }
        $this->getJson($this->dayUrl('2026-08-28'))->assertOk()->assertJsonPath('editable', false)->assertJsonPath('state', 'complete');

        $this->travelTo(now()->addDay());
        $this->protocol->update(['status' => 'active']);
        $this->travelTo(now()->addDay());
        $this->protocol->update(['status' => 'paused']);
        $duringFirstPause = $this->intakeOperation($item->id, '2026-08-30', 1);
        $this->postJson('/api/sync/upload', ['operations' => [$dose, $duringFirstPause]])
            ->assertOk()->assertJson(['applied' => 1, 'skipped' => 1]);
        $this->assertDatabaseMissing('protocol_supplement_intakes', ['id' => $duringFirstPause['id']]);

        // Resume on the second pause day. Only a date entirely before a pause is recoverable.
        $this->protocol->update(['status' => 'active']);
        $this->travelTo(now()->addDay());
        $this->protocol->update(['status' => 'paused']);
        $ambiguous = $this->intakeOperation($item->id, '2026-09-01', 1);
        $resumed = $this->intakeOperation($item->id, '2026-08-31', 1);
        $this->postJson('/api/sync/upload', ['operations' => [$ambiguous, $resumed]])
            ->assertOk()->assertJson(['applied' => 1, 'skipped' => 1]);
        $this->assertDatabaseHas('protocol_supplement_intakes', ['id' => $resumed['id'], 'done' => true]);

        // Keeping the first active period does not extend the upload window.
        $this->travelTo(now()->addDays(10));
        $this->protocol->update(['status' => 'active']);
        $this->protocol->update(['status' => 'paused']);
        $this->assertTrue(app(\App\Support\ProtocolCompletion::class)->beforeKnownPause($this->protocol, '2026-08-29'));
        $this->postJson('/api/sync/upload', ['operations' => [$dose]])
            ->assertOk()->assertJson(['applied' => 0, 'skipped' => 1]);
    }

    public function test_pausing_a_legacy_active_plan_uses_the_owners_date_and_last_known_active_state(): void
    {
        $item = $this->protocol->phases()->first()->supplements()->first();
        DB::table('protocols')->where('id', $this->protocol->id)->update([
            'intake_active_periods' => null, 'updated_at' => '2026-08-26 12:00:00', 'published_at' => '2026-08-22 12:00:00',
        ]);
        $this->travelTo(\Carbon\CarbonImmutable::parse('2026-08-27 22:30:00', 'UTC'));
        $this->protocol->refresh()->update(['status' => 'paused']);
        $this->protocol->update(['status' => 'archived', 'archived_previous_status' => 'paused']);
        $this->protocol->update(['status' => 'paused', 'archived_previous_status' => null]);
        $operations = array_map(fn ($date) => $this->intakeOperation($item->id, $date, 1),
            ['2026-08-25', '2026-08-27', '2026-08-28']);
        $this->postJson('/api/sync/upload', ['timezone' => 'America/New_York', 'operations' => $operations])
            ->assertOk()->assertJson(['applied' => 1, 'skipped' => 2]);
        $this->assertDatabaseHas('protocol_supplement_intakes', ['id' => $operations[1]['id'], 'done' => true]);
    }

    public function test_unknown_pause_start_is_not_inferred_from_later_edits_or_restores(): void
    {
        $item = $this->protocol->phases()->first()->supplements()->first();
        DB::table('protocols')->where('id', $this->protocol->id)->update(['status' => 'paused', 'intake_active_periods' => null]);
        $this->protocol->refresh()->update(['status' => 'archived', 'archived_previous_status' => 'paused']);
        $this->protocol->update(['status' => 'paused', 'archived_previous_status' => null]);
        $dose = $this->intakeOperation($item->id, '2026-08-27', 1);
        $this->postJson('/api/sync/upload', ['operations' => [$dose]])->assertOk()->assertJson(['applied' => 0, 'skipped' => 1]);
        $this->assertDatabaseMissing('protocol_supplement_intakes', ['id' => $dose['id']]);
    }

    public function test_paused_and_completed_protocol_days_remain_readable_but_cannot_be_changed(): void
    {
        $item = $this->protocol->phases()->first()->supplements()->first();
        foreach (['paused', 'completed'] as $status) {
            $this->protocol->update(['status' => $status]);
            $this->getJson($this->dayUrl('2026-08-27'))->assertOk()
                ->assertJsonPath('editable', false)->assertJsonPath('items.0.id', $item->id)
                ->assertJsonPath('items.0.done', false);
            $this->postJson('/api/horses/'.$this->horse->id.'/protocol-day', [
                'protocol_id' => $this->protocol->id, 'date' => '2026-08-27',
                'item_id' => $item->id, 'done' => true, 'timezone' => 'Europe/Amsterdam',
            ])->assertNotFound();
            $this->getJson($this->dayUrl('2026-08-27'))->assertOk()->assertJsonPath('items.0.done', false);
        }
        $this->assertDatabaseCount('protocol_supplement_intakes', 0);
        $this->protocol->update(['status' => 'active']);
        $this->getJson($this->dayUrl('2026-08-27'))->assertOk()->assertJsonPath('editable', true);
    }

    public function test_calendar_history_stops_on_the_actual_completion_day(): void
    {
        $this->protocol->update(['status' => 'completed']);
        $this->travel(3)->days();
        $this->protocol->update(['title' => 'Bijgewerkt']);
        $this->assertSame('2026-08-28', $this->protocol->fresh()->completed_on?->toDateString());
        // A pre-upgrade snapshot past the boundary must also stay out of the calendar and day API.
        DB::table('protocol_day_snapshots')->insert(['protocol_id' => $this->protocol->id,
            'date' => '2026-08-29', 'items' => '[]', 'created_at' => now(), 'updated_at' => now()]);
        $cells = collect($this->getJson('/api/horses/'.$this->horse->id.'/dashboard?timezone=Europe/Amsterdam')
            ->assertOk()->json('protocol.calendar.cells'))->filter()->keyBy('date');
        $this->assertTrue($cells['2026-08-28']['available']);
        foreach (['2026-08-29', '2026-08-30', '2026-08-31'] as $date) {
            $this->assertFalse($cells[$date]['available']);
            $this->assertFalse($cells[$date]['isToday']);
            $this->assertSame('default', $cells[$date]['state']);
            $this->assertSame(0, $cells[$date]['total']);
        }
        $this->getJson($this->dayUrl('2026-08-28'))->assertOk()->assertJsonPath('editable', false);
        $this->getJson($this->dayUrl('2026-08-29'))->assertUnprocessable()
            ->assertJsonPath('message', 'Het herstelplan was op deze dag al afgerond.');
        $this->assertDatabaseMissing('protocol_day_snapshots', ['protocol_id' => $this->protocol->id, 'date' => '2026-08-30']);
        $this->protocol->update(['status' => 'archived', 'archived_previous_status' => 'completed']);
        $this->protocol->update(['status' => 'completed', 'archived_previous_status' => null]);
        $this->assertSame('2026-08-28', $this->protocol->fresh()->completed_on?->toDateString());
        $this->protocol->update(['status' => 'active']);
        $this->assertNull($this->protocol->fresh()->completed_on?->toDateString());
    }

    public function test_released_apps_do_not_receive_a_paused_or_completed_plan_they_would_offer_to_tick_off(): void
    {
        $url = '/api/horses/'.$this->horse->id.'/dashboard';
        foreach (['paused', 'completed'] as $status) {
            $this->protocol->update(['status' => $status]);
            $released = $this->withHeaders(['X-Released-App' => '1'])->getJson($url)->assertOk()->assertJsonPath('protocol', null)->json();
            $this->assertSame([], $released['horseProtocols'], $status);
            $this->flushHeaders();
            $this->getJson($url)->assertOk()->assertJsonPath('protocol.id', $this->protocol->id)->assertJsonPath('protocol.'.$status, true);
        }
        $this->protocol->update(['status' => 'active']);
        $this->withHeaders(['X-Released-App' => '1'])->getJson($url)->assertOk()->assertJsonPath('protocol.id', $this->protocol->id)
            ->assertJsonPath('horseProtocols.0.id', $this->protocol->id);
    }

    public function test_home_and_the_protocol_tab_show_the_same_plan_of_a_horse(): void
    {
        $url = '/api/horses/'.$this->horse->id.'/dashboard';
        $older = $this->horse->protocols()->create(['title' => 'Earlier plan', 'status' => 'completed',
            'published_at' => now()->subMonths(6), 'started_at' => '2026-02-01', 'total_weeks' => 4]);
        $loadedPhases = [];
        \App\Models\ProtocolPhase::retrieved(function ($phase) use (&$loadedPhases) {
            $loadedPhases[] = $phase->protocol_id;
        });
        $older->phases()->create(['protocol_template_phase_id' => $this->protocol->phases()->value('protocol_template_phase_id'),
            'title' => 'Historical phase', 'order' => 1, 'state' => 'upcoming']);
        $this->getJson($url)->assertOk()->assertJsonPath('protocol.id', $this->protocol->id)
            ->assertJsonPath('horseProtocols.0.id', $this->protocol->id);
        $this->assertNotContains($older->id, $loadedPhases);
        // The paused plan is the one the Protocol tab opens; Home must not offer the older one as a card.
        $this->protocol->update(['status' => 'paused']);
        $this->getJson($url)->assertOk()->assertJsonPath('protocol.id', $this->protocol->id)->assertJsonPath('horseProtocols', []);
        $this->protocol->update(['status' => 'archived']);
        $this->getJson($url)->assertOk()->assertJsonPath('protocol.id', $older->id)->assertJsonPath('horseProtocols.0.id', $older->id);
    }

    public function test_a_completed_plan_is_shown_with_the_offer_to_buy_the_next_protocol(): void
    {
        $url = '/api/horses/'.$this->horse->id.'/dashboard';
        $this->getJson($url)->assertOk()->assertJsonPath('showPlusUpsell', false);
        $this->protocol->update(['status' => 'completed']);
        // Until a week after the last day (11 September) the follow-up goes through the health evaluation.
        $this->getJson($url)->assertOk()->assertJsonPath('protocol.id', $this->protocol->id)->assertJsonPath('showPlusUpsell', false);
        $this->travelTo(now()->setDate(2026, 9, 19)->setTime(12, 0));
        $this->getJson($url)->assertOk()->assertJsonPath('protocol.id', $this->protocol->id)->assertJsonPath('showPlusUpsell', true);
        // Once the next protocol is bought, its intake takes over and the offer goes away.
        Protocol::create(['horse_id' => $this->horse->id, 'title' => 'Persoonlijk protocol', 'status' => 'draft']);
        $this->getJson($url)->assertOk()->assertJsonPath('protocol.id', $this->protocol->id)->assertJsonPath('showPlusUpsell', false);
        // Released apps do not get the finished plan; they keep the offer they always had.
        Protocol::where('status', 'draft')->delete();
        $this->getJson($url, ['X-Released-App' => '1'])->assertOk()->assertJsonPath('protocol', null)->assertJsonPath('showPlusUpsell', true);
    }

    public function test_reading_inactive_protocol_history_still_requires_publication_and_ownership(): void
    {
        $this->protocol->update(['status' => 'paused', 'published_at' => null]);
        $this->getJson($this->dayUrl('2026-08-27'))->assertNotFound();
        $this->protocol->update(['published_at' => now()->addDay()]);
        $this->getJson($this->dayUrl('2026-08-27'))->assertNotFound();
        $this->protocol->update(['published_at' => now()->subDay()]);
        $this->horse->update(['owner_id' => User::factory()->create()->id]);
        $this->getJson($this->dayUrl('2026-08-27'))->assertNotFound();
    }

    public function test_twice_daily_gifts_have_separate_today_and_history_checkmarks(): void
    {
        $item = $this->protocol->phases()->first()->supplements()->first();
        $item->update(['administrations_per_day' => 2]);
        \App\Models\ProtocolSupplementIntake::create([
            'protocol_phase_supplement_id' => $item->id, 'horse_id' => $this->horse->id,
            'date' => '2026-08-28', 'administration' => 2, 'done' => true,
        ]);
        $today = $this->getJson('/api/horses/'.$this->horse->id.'/dashboard')->assertOk()->json('protocol.today');
        $this->assertSame(2, $today['total']);
        $this->assertSame(1, $today['done']);
        $this->assertFalse($today['items'][0]['done']);
        $this->assertSame(1, $today['items'][0]['administration']);
        $this->assertTrue($today['items'][1]['done']);
        $this->assertSame(2, $today['items'][1]['administration']);
        $this->assertSame($item->phase->id, $today['items'][1]['phaseId']);
        $cells = $this->getJson('/api/horses/'.$this->horse->id.'/dashboard')->assertOk()->json('protocol.calendar.cells');
        $cell = collect($cells)->filter()->firstWhere('date', '2026-08-28');
        $this->assertSame(2, $cell['total']);
        $this->assertSame(1, $cell['done']);

        $this->postJson('/api/horses/'.$this->horse->id.'/protocol-day', [
            'protocol_id' => $this->protocol->id, 'date' => '2026-08-27', 'item_id' => $item->id,
            'administration' => 2, 'done' => true, 'timezone' => 'Europe/Amsterdam',
        ])->assertOk()->assertJsonPath('items.0.done', false)->assertJsonPath('items.1.done', true)->assertJsonPath('state', 'partial');
        $historyCells = $this->getJson('/api/horses/'.$this->horse->id.'/dashboard')->assertOk()->json('protocol.calendar.cells');
        $historyCell = collect($historyCells)->filter()->firstWhere('date', '2026-08-27');
        $this->assertSame(2, $historyCell['total']);
        $this->assertSame(1, $historyCell['done']);
        // Keep a valid offline dose even if the current plan no longer includes it.
        $this->postJson('/api/sync/upload', ['operations' => [[
            'op' => 'PUT', 'type' => 'protocol_supplement_intakes', 'id' => (string) Str::uuid(),
            'data' => ['horse_id' => $this->horse->id, 'protocol_phase_supplement_id' => $item->id,
                'date' => '2026-08-28', 'done' => true, 'administration' => 3],
        ]]])->assertOk()->assertJson(['applied' => 1, 'skipped' => 0]);
        $this->assertDatabaseHas('protocol_supplement_intakes', ['protocol_phase_supplement_id' => $item->id, 'administration' => 3, 'done' => true]);
        $this->getJson('/api/horses/'.$this->horse->id.'/dashboard')->assertOk()
            ->assertJsonPath('protocol.today.total', 2)->assertJsonPath('protocol.today.done', 1);
        $this->getJson('/api/horses/'.$this->horse->id.'/dashboard', ['X-Released-App' => '1'])->assertOk()
            ->assertJsonCount(2, 'protocol.today.items');
        foreach ([0, 25, 'twee'] as $invalid) {
            $this->postJson('/api/sync/upload', ['operations' => [[
                'op' => 'PUT', 'type' => 'protocol_supplement_intakes', 'id' => (string) Str::uuid(),
                'data' => ['horse_id' => $this->horse->id, 'protocol_phase_supplement_id' => $item->id,
                    'date' => '2026-08-28', 'done' => true, 'administration' => $invalid],
            ]]])->assertUnprocessable();
        }
        // The direct day endpoint keeps rejecting doses that were not on that day.
        $this->postJson('/api/horses/'.$this->horse->id.'/protocol-day', [
            'protocol_id' => $this->protocol->id, 'date' => '2026-08-27', 'item_id' => $item->id,
            'administration' => 3, 'done' => true, 'timezone' => 'Europe/Amsterdam',
        ])->assertUnprocessable();
    }

    /** Links the first phase item to a twice-daily catalog product, as published protocols follow the catalog. */
    private function twiceDailyCatalogItem(): array
    {
        $item = $this->protocol->phases()->first()->supplements()->first();
        $catalog = \App\Models\Supplement::create([
            'protocol_template_phase_id' => $item->phase->protocol_template_phase_id,
            'name' => 'Herb 1', 'supplement_type' => 'kruid', 'administrations_per_day' => 2,
        ]);
        $item->update(['supplement_id' => $catalog->id, 'administrations_per_day' => 2]);

        return [$item->fresh(), $catalog];
    }

    private function intakeOperation(string $itemId, string $date, int $administration, array $extra = []): array
    {
        return ['op' => 'PUT', 'type' => 'protocol_supplement_intakes', 'id' => (string) Str::uuid(), 'data' => $extra + [
            'horse_id' => $this->horse->id, 'protocol_phase_supplement_id' => $itemId,
            'date' => $date, 'done' => true, 'administration' => $administration,
        ]];
    }

    public function test_offline_dose_survives_a_lower_frequency_and_later_requests_can_update_it(): void
    {
        [$item, $catalog] = $this->twiceDailyCatalogItem();
        // The admin lowers the live frequency while the owner's device is offline.
        $catalog->update(['administrations_per_day' => 1]);
        $stale = $this->intakeOperation($item->id, '2026-08-28', 2);
        $valid = $this->intakeOperation($item->id, '2026-08-28', 1);
        foreach ([1, 2] as $attempt) {
            $this->postJson('/api/sync/upload', ['operations' => [$stale]])->assertOk()
                ->assertJson(['applied' => 1, 'skipped' => 0]);
            $this->assertDatabaseHas('protocol_supplement_intakes', ['id' => $stale['id'], 'administration' => 2, 'done' => true]);
        }
        // A later upload contains the uncheck made offline, followed by unrelated work.
        $batch = ['timezone' => 'Europe/Amsterdam', 'operations' => [
            ['op' => 'PATCH', 'type' => 'protocol_supplement_intakes', 'id' => $stale['id'], 'data' => ['done' => false]],
            $valid,
            ['op' => 'PATCH', 'type' => 'horses', 'id' => $this->horse->id, 'data' => ['name' => 'Renamed offline']],
        ]];

        // A retry of the same acknowledged batch is equally harmless.
        foreach ([1, 2] as $attempt) {
            $this->postJson('/api/sync/upload', $batch)->assertOk()->assertJson(['applied' => 3, 'skipped' => 0]);
            $this->assertDatabaseHas('protocol_supplement_intakes', ['id' => $stale['id'], 'done' => false]);
            $this->assertDatabaseHas('protocol_supplement_intakes', ['protocol_phase_supplement_id' => $item->id, 'administration' => 1, 'done' => true]);
            $this->assertSame(1, \App\Models\ProtocolSupplementIntake::where('protocol_phase_supplement_id', $item->id)->where('administration', 1)->count());
            $this->assertSame('Renamed offline', $this->horse->fresh()->name);
        }
        $this->getJson('/api/horses/'.$this->horse->id.'/dashboard?timezone=Europe/Amsterdam')->assertOk()
            ->assertJsonPath('protocol.today.total', 1)->assertJsonPath('protocol.today.done', 1);

        // Ownership, immutable identity, date and item scheduling checks still reject the whole batch.
        $phaseTwoItem = $this->protocol->phases()->reorder('order', 'desc')->first()->supplements()->first();
        $other = Horse::create(['owner_id' => User::factory()->create()->id, 'name' => 'Other', 'status' => 'active']);
        $rejections = [
            [422, $this->intakeOperation($phaseTwoItem->id, '2026-08-28', 2)],
            [422, $this->intakeOperation($item->id, '2026-08-29', 2)],
            [422, $this->intakeOperation($item->id, '28-08-2026', 2)],
            [422, $this->intakeOperation($item->id, '2026-08-28', 25)],
            [422, ['op' => 'PATCH', 'type' => 'protocol_supplement_intakes', 'id' => $valid['id'], 'data' => ['administration' => 2]]],
            [403, $this->intakeOperation($item->id, '2026-08-28', 2, ['horse_id' => $other->id])],
        ];
        foreach ($rejections as [$status, $operation]) {
            $this->postJson('/api/sync/upload', ['timezone' => 'Europe/Amsterdam', 'operations' => [
                ['op' => 'PATCH', 'type' => 'horses', 'id' => $this->horse->id, 'data' => ['name' => 'Rolled back']],
                $operation,
            ]])->assertStatus($status);
            $this->assertSame('Renamed offline', $this->horse->fresh()->name);
        }
        $this->assertSame(1, \App\Models\ProtocolSupplementIntake::where('protocol_phase_supplement_id', $item->id)->where('administration', 2)->count());
        // Restoring the frequency exposes the recorded state instead of inventing a new one.
        $catalog->update(['administrations_per_day' => 2]);
        $this->getJson('/api/horses/'.$this->horse->id.'/dashboard?timezone=Europe/Amsterdam')->assertOk()
            ->assertJsonPath('protocol.today.total', 2)->assertJsonPath('protocol.today.done', 1)
            ->assertJsonPath('protocol.today.items.1.done', false);
    }

    public function test_unscheduled_dose_ids_from_multiple_devices_merge_and_remain_editable(): void
    {
        [$item, $catalog] = $this->twiceDailyCatalogItem();
        $catalog->update(['administrations_per_day' => 1]);
        foreach (['2026-08-28', '2026-08-27'] as $date) {
            $first = $this->intakeOperation($item->id, $date, 2);
            $second = $this->intakeOperation($item->id, $date, 2);
            foreach ([$first, $second, $second] as $operation) {
                $this->postJson('/api/sync/upload', ['operations' => [$operation]])->assertOk()
                    ->assertJson(['applied' => 1, 'skipped' => 0]);
            }
            $this->assertSame(1, $item->intakes()->whereDate('date', $date)->where('administration', 2)->count());
            $this->assertDatabaseHas('protocol_intake_client_ids', [
                'user_id' => $this->owner->id, 'client_id' => $second['id'], 'intake_id' => $first['id'],
            ]);
            $this->postJson('/api/sync/upload', ['operations' => [
                ['op' => 'PATCH', 'type' => 'protocol_supplement_intakes', 'id' => $second['id'], 'data' => ['done' => false]],
            ]])->assertOk()->assertJson(['applied' => 1, 'skipped' => 0]);
            $this->assertDatabaseHas('protocol_supplement_intakes', ['id' => $first['id'], 'done' => false]);
            $this->postJson('/api/sync/upload', ['operations' => [
                ['op' => 'DELETE', 'type' => 'protocol_supplement_intakes', 'id' => $second['id']],
            ]])->assertOk()->assertJson(['applied' => 1, 'skipped' => 0]);
            $this->assertDatabaseMissing('protocol_supplement_intakes', ['id' => $first['id']]);
        }
    }

    public function test_history_keeps_its_frozen_frequency_while_unscheduled_records_remain_writable(): void
    {
        [$item, $catalog] = $this->twiceDailyCatalogItem();
        // August 27 is frozen with two doses before the frequency is lowered.
        $this->getJson($this->dayUrl('2026-08-27'))->assertOk()->assertJsonCount(2, 'items');
        $catalog->update(['administrations_per_day' => 1]);
        $frozen = $this->intakeOperation($item->id, '2026-08-27', 2);
        $this->postJson('/api/sync/upload', ['timezone' => 'Europe/Amsterdam', 'operations' => [$frozen]])
            ->assertOk()->assertJson(['applied' => 1, 'skipped' => 0]);
        $this->getJson($this->dayUrl('2026-08-27'))->assertOk()->assertJsonCount(2, 'items')
            ->assertJsonPath('items.0.done', false)->assertJsonPath('items.1.administration', 2)
            ->assertJsonPath('items.1.done', true)->assertJsonPath('state', 'partial');
        $this->postJson('/api/sync/upload', ['timezone' => 'Europe/Amsterdam', 'operations' => [
            ['op' => 'PATCH', 'type' => 'protocol_supplement_intakes', 'id' => $frozen['id'], 'data' => ['done' => false]],
        ]])->assertOk()->assertJson(['applied' => 1, 'skipped' => 0]);
        $this->getJson($this->dayUrl('2026-08-27'))->assertOk()->assertJsonPath('items.1.done', false)->assertJsonPath('state', 'missed');

        // August 28's second dose was queued offline, but the day is first frozen at once daily.
        $this->travelTo(now()->setDate(2026, 8, 29));
        $stale = $this->intakeOperation($item->id, '2026-08-28', 2);
        $valid = $this->intakeOperation($item->id, '2026-08-28', 1);
        $this->postJson('/api/sync/upload', ['timezone' => 'Europe/Amsterdam', 'operations' => [$valid]])
            ->assertOk()->assertJson(['applied' => 1, 'skipped' => 0]);
        $snapshot = DB::table('protocol_day_snapshots')->where('protocol_id', $this->protocol->id)->where('date', '2026-08-28')->value('items');
        // The legacy checkmark must use the frozen frequency, even if today's catalog differs.
        $catalog->update(['administrations_per_day' => 3]);
        $this->postJson('/api/sync/upload', ['operations' => [$stale]])->assertOk()->assertJson(['applied' => 1, 'skipped' => 0]);
        $this->assertDatabaseHas('protocol_supplement_intakes', ['id' => $stale['id'], 'done' => true, 'day_done' => true]);
        $this->postJson('/api/sync/upload', ['operations' => [
            ['op' => 'PATCH', 'type' => 'protocol_supplement_intakes', 'id' => $stale['id'], 'data' => ['done' => false]],
        ]])->assertOk()->assertJson(['applied' => 1, 'skipped' => 0]);
        $this->assertDatabaseHas('protocol_supplement_intakes', ['id' => $stale['id'], 'done' => false, 'day_done' => true]);
        $this->assertSame($snapshot, DB::table('protocol_day_snapshots')->where('protocol_id', $this->protocol->id)->where('date', '2026-08-28')->value('items'));
        $this->getJson($this->dayUrl('2026-08-28'))->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.done', true)->assertJsonPath('state', 'complete');
        // Items that were never on the frozen day still reject.
        $phaseTwoItem = $this->protocol->phases()->reorder('order', 'desc')->first()->supplements()->first();
        $this->postJson('/api/sync/upload', ['timezone' => 'Europe/Amsterdam', 'operations' => [
            $this->intakeOperation($phaseTwoItem->id, '2026-08-28', 1),
        ]])->assertUnprocessable();
    }

    public function test_home_promotion_defaults_and_admin_edits_reach_the_dashboard(): void
    {
        $url = '/api/horses/'.$this->horse->id.'/dashboard';
        $this->getJson($url)->assertOk()
            ->assertJsonPath('homeUpsell.title', 'Twijfel je wat jouw paard écht nodig heeft?')
            ->assertJsonPath('homeUpsell.button', 'Ontdek EquiBoost');

        $this->actingAs(\App\Models\AdminUser::create([
            'name' => 'Editor', 'email' => 'home-editor@example.test', 'password' => 'password',
            'role' => 'content_editor', 'active' => true,
        ]), 'admin');
        $content = \App\Models\PlusPage::current()->payload()['content'];
        $content['homeTitle'] = 'Eigen kop';
        $content['homeBody'] = 'Eigen omschrijving';
        $content['homeButton'] = 'Bekijk mijn traject';
        $this->post('/admin/plus-page', ['content' => json_encode($content)])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->getJson($url)->assertOk()->assertJsonPath('homeUpsell', [
            'title' => 'Eigen kop', 'body' => 'Eigen omschrijving', 'button' => 'Bekijk mijn traject',
        ]);
    }

    public function test_account_without_an_active_horse_has_a_personal_home_and_four_published_recommendations(): void
    {
        $this->horse->update(['status' => 'archived']);
        $this->owner->update(['name' => 'Shelley Example']);
        $this->travelTo(now()->setTime(8, 0));
        $published = [];
        for ($i = 0; $i < 6; $i++) {
            $published[] = LibraryItem::create(['slug' => 'available-'.$i, 'title' => 'Available '.$i, 'format' => 'article', 'credit_cost' => $i, 'published_at' => now()->subDay()]);
        }
        DB::table('library_unlocks')->insert(['user_id' => $this->owner->id, 'item_id' => $published[1]->id]);
        $draft = LibraryItem::create(['slug' => 'draft', 'title' => 'Draft', 'format' => 'article', 'credit_cost' => 0]);
        $future = LibraryItem::create(['slug' => 'future', 'title' => 'Future', 'format' => 'article', 'credit_cost' => 0, 'published_at' => now()->addDay()]);
        $response = $this->getJson('/api/home?timezone=Europe/Amsterdam')->assertOk()
            ->assertJsonPath('greeting', 'Goedemorgen, Shelley')
            ->assertJsonPath('variant', 'without-horse')->assertJsonPath('horse.id', '')
            ->assertJsonPath('protocol', null)->assertJsonPath('showPlusUpsell', false)
            ->assertJsonCount(4, 'recommendations');
        foreach ([$published[1]->id, $draft->id, $future->id] as $id) {
            $this->assertNotContains($id, array_column($response->json('recommendations'), 'id'));
        }
        $this->getJson('/api/home?timezone=Not/AZone')->assertUnprocessable();
        $this->owner->update(['disabled_at' => now()]);
        $this->getJson('/api/home')->assertNotFound();
    }

    public function test_adding_a_horse_returns_the_existing_basic_then_active_protocol_variant(): void
    {
        $this->horse->update(['status' => 'archived']);
        $this->getJson('/api/home')->assertOk()->assertJsonPath('protocol', null);
        $horse = Horse::create(['owner_id' => $this->owner->id, 'name' => 'New horse', 'status' => 'active']);
        $url = '/api/horses/'.$horse->id.'/dashboard';
        $this->getJson($url)->assertOk()->assertJsonPath('variant', 'basic')->assertJsonPath('protocol', null);
        $protocol = $this->protocol->replicate()->fill(['horse_id' => $horse->id]);
        $protocol->save();
        $this->getJson($url)->assertOk()->assertJsonPath('variant', 'plus')->assertJsonPath('protocol.id', $protocol->id);
    }

    public function test_historical_days_use_their_phase_and_update_calendar_after_checking_and_unchecking(): void
    {
        $this->travelTo(now()->setDate(2026, 9, 3));
        $date = '2026-08-27';
        $day = $this->getJson($this->dayUrl($date))->assertOk()->assertJsonPath('items.0.name', 'Herb 1')
            ->assertJsonPath('editable', true)->assertJsonPath('state', 'missed');
        $itemId = $day->json('items.0.id');
        foreach ([true => 'complete', false => 'missed'] as $done => $state) {
            $this->postJson($this->dayUrl($date), ['item_id' => $itemId, 'done' => (bool) $done])
                ->assertOk()->assertJsonPath('items.0.done', (bool) $done)->assertJsonPath('state', $state);
            $calendar = $this->getJson('/api/horses/'.$this->horse->id.'/dashboard?month=2026-08')->assertOk()->json('protocol.calendar.cells');
            $this->assertSame($state, collect($calendar)->filter()->firstWhere('date', $date)['state']);
        }
        $futureItem = $this->protocol->phases()->reorder('order', 'desc')->first()->supplements()->first()->id;
        $this->postJson($this->dayUrl($date), ['item_id' => $futureItem, 'done' => true])->assertUnprocessable();
    }

    public function test_historical_correction_window_is_inclusive_and_older_days_are_read_only(): void
    {
        $this->travelTo(now()->setDate(2026, 9, 1));
        $itemId = $this->getJson($this->dayUrl('2026-08-25'))->assertOk()->assertJsonPath('editable', true)->json('items.0.id');
        $this->postJson($this->dayUrl('2026-08-25'), ['item_id' => $itemId, 'done' => true])->assertOk();
        $this->postJson($this->dayUrl('2026-08-25'), ['item_id' => $itemId, 'done' => false])->assertOk();
        $this->getJson($this->dayUrl('2026-08-24'))->assertOk()->assertJsonPath('editable', false);
        foreach ([true, false] as $done) {
            $this->postJson($this->dayUrl('2026-08-24'), ['item_id' => $itemId, 'done' => $done])->assertUnprocessable();
        }
        foreach (['2026-09-01', '2026-09-02'] as $date) {
            $this->getJson($this->dayUrl($date))->assertUnprocessable();
            $this->postJson($this->dayUrl($date), ['item_id' => $itemId, 'done' => true])->assertUnprocessable();
        }
        $this->getJson($this->dayUrl('2026-08-14'))->assertNotFound();
    }

    public function test_preserved_items_and_checkmarks_survive_removal_and_support_corrections(): void
    {
        $item = $this->protocol->phases()->first()->supplements()->first();
        $item->intakes()->create(['horse_id' => $this->horse->id, 'date' => '2026-08-27', 'dosage' => '20 g', 'done' => true]);
        $this->getJson($this->dayUrl('2026-08-27'))->assertOk()->assertJsonPath('items.0.done', true);
        $item->delete();
        $this->getJson($this->dayUrl('2026-08-27'))->assertOk()->assertJsonPath('items.0.name', 'Herb 1')->assertJsonPath('items.0.dosage', '20 g')->assertJsonPath('items.0.done', true);
        $this->postJson($this->dayUrl('2026-08-27'), ['item_id' => $item->id, 'done' => false])->assertOk()->assertJsonPath('state', 'missed');
        $this->postJson($this->dayUrl('2026-08-27'), ['item_id' => $item->id, 'done' => true])->assertOk()->assertJsonPath('state', 'complete');
    }

    public function test_history_is_owner_scoped_and_requires_a_published_protocol(): void
    {
        $other = Horse::create(['owner_id' => User::factory()->create()->id, 'name' => 'Other', 'status' => 'active']);
        $url = str_replace($this->horse->id, $other->id, $this->dayUrl('2026-08-27'));
        $this->getJson($url)->assertNotFound();
        $this->postJson($url, ['item_id' => (string) Str::uuid(), 'done' => true])->assertNotFound();
        $this->protocol->update(['published_at' => null]);
        $this->getJson($this->dayUrl('2026-08-27'))->assertNotFound();
    }

    public function test_sync_upload_cannot_bypass_date_or_plan_limits_and_updates_history(): void
    {
        $item = $this->protocol->phases()->first()->supplements()->first();
        $id = (string) Str::uuid();
        $operation = ['op' => 'PUT', 'type' => 'protocol_supplement_intakes', 'id' => $id, 'data' => [
            'protocol_phase_supplement_id' => $item->id, 'horse_id' => $this->horse->id,
            'date' => '2026-08-27', 'done' => true, 'dosage' => '20 g',
        ]];
        $this->getJson($this->dayUrl('2026-08-27'))->assertOk();
        $this->postJson('/api/sync/upload', ['operations' => [$operation]])->assertOk();
        $this->getJson($this->dayUrl('2026-08-27'))->assertJsonPath('state', 'complete');
        $future = $operation;
        $future['id'] = (string) Str::uuid();
        $future['data']['date'] = '2026-08-29';
        $this->postJson('/api/sync/upload', ['operations' => [$future]])->assertUnprocessable();
        // Ticks older than the correction window are acknowledged without being stored, so an
        // offline queue that waited too long does not block the device's later uploads.
        foreach (['2026-08-20', '2026-08-13'] as $date) {
            $stale = $operation;
            $stale['id'] = (string) Str::uuid();
            $stale['data']['date'] = $date;
            $this->postJson('/api/sync/upload', ['operations' => [
                $stale,
                ['op' => 'PATCH', 'type' => 'horses', 'id' => $this->horse->id, 'data' => ['name' => 'Synced after '.$date]],
            ]])->assertOk()->assertJson(['applied' => 1, 'skipped' => 1]);
            $this->assertDatabaseMissing('protocol_supplement_intakes', ['id' => $stale['id']]);
            $this->assertSame('Synced after '.$date, $this->horse->fresh()->name);
        }
        $this->postJson('/api/sync/upload', ['operations' => [['op' => 'PATCH', 'type' => 'protocol_supplement_intakes', 'id' => $id, 'data' => ['done' => false]]]])->assertOk();
        $this->getJson($this->dayUrl('2026-08-27'))->assertJsonPath('state', 'missed');
    }

    public function test_sync_date_limits_use_the_same_device_timezone_as_the_dashboard(): void
    {
        $this->travelTo(now()->setDate(2026, 8, 27)->setTime(12, 30));
        $item = $this->protocol->phases()->first()->supplements()->first();
        $this->postJson('/api/sync/upload', ['timezone' => 'Pacific/Kiritimati', 'operations' => [[
            'op' => 'PUT', 'type' => 'protocol_supplement_intakes', 'id' => (string) Str::uuid(),
            'data' => ['protocol_phase_supplement_id' => $item->id, 'horse_id' => $this->horse->id, 'date' => '2026-08-28', 'done' => true],
        ]]])->assertOk();
        $this->getJson('/api/horses/'.$this->horse->id.'/dashboard?timezone=Pacific/Kiritimati')
            ->assertOk()->assertJsonPath('date', '2026-08-28')->assertJsonPath('protocol.today.done', 1);
    }

    public function test_phase_labels_use_duration_and_each_phases_own_week(): void
    {
        $this->getJson('/api/horses/'.$this->horse->id.'/dashboard')->assertOk()
            ->assertJsonPath('protocol.phases.0.durationLabel', 'Duur: 2 weken')
            ->assertJsonPath('protocol.phases.0.statusLabel', 'Actief · week 2 van 2');
        $phase = $this->protocol->phases()->reorder('order', 'desc')->first();
        foreach ($phase->weeks as $week) {
            $week->update(['protocol_week_number' => $week->protocol_week_number - 1]);
        }
        $this->getJson('/api/horses/'.$this->horse->id.'/dashboard')->assertOk()
            ->assertJsonPath('protocol.phases.0.statusLabel', 'Actief · week 2 van 2')
            ->assertJsonPath('protocol.phases.1.statusLabel', 'Actief · week 1 van 2');
    }

    public function test_home_returns_up_to_four_published_recommendations_with_access_metadata(): void
    {
        $items = collect(range(1, 5))->map(fn ($i) => LibraryItem::create([
            'title' => 'Lesson '.$i, 'slug' => 'home-lesson-'.$i, 'format' => $i === 1 ? 'audio' : 'article',
            'published_at' => now()->subDay(), 'is_plus' => true, 'credit_cost' => 0,
        ]));
        LibraryItem::create(['title' => 'Draft', 'slug' => 'draft', 'format' => 'article']);
        $url = '/api/horses/'.$this->horse->id.'/dashboard';
        $first = $this->getJson($url)->assertOk()->assertJsonCount(4, 'recommendations');
        $this->assertCount(4, array_unique(array_column($first->json('recommendations'), 'id')));
        foreach ($first->json('recommendations') as $item) {
            $this->assertTrue($items->contains('id', $item['id']));
            $this->assertTrue($item['isPlus']);
        }
        $this->assertSame($first->json('recommendations'), $this->getJson($url)->json('recommendations'));
        $items->skip(2)->each(fn ($item) => $item->update(['published_at' => now()->addDay()]));
        $this->getJson($url)->assertJsonCount(2, 'recommendations');
        $this->protocol->update(['status' => 'draft']);
        $this->getJson($url)->assertJsonPath('variant', 'basic')->assertJsonCount(2, 'recommendations');
    }

    public function test_recommendations_exclude_accessible_items_and_replace_a_new_unlock(): void
    {
        $items = collect(range(1, 6))->map(fn ($i) => LibraryItem::create([
            'title' => 'Paid '.$i, 'slug' => 'paid-'.$i, 'format' => 'video', 'credit_cost' => 2,
            'published_at' => now()->subDay(),
        ]));
        $free = LibraryItem::create(['title' => 'Free', 'slug' => 'free', 'format' => 'article', 'credit_cost' => 0, 'published_at' => now()->subDay()]);
        $plus = LibraryItem::create(['title' => 'Plus', 'slug' => 'plus-only', 'format' => 'audio', 'is_plus' => true, 'published_at' => now()->subDay()]);
        $plan = Plan::create(['slug' => 'plus', 'name' => 'Plus', 'label' => 'Plus', 'price_cents' => 100, 'interval' => 'month']);
        $subscription = $this->owner->subscriptions()->create(['plan_id' => $plan->id, 'status' => 'active', 'price_cents' => 100, 'interval' => 'month', 'paid_through' => now()->addMonth()]);
        DB::table('library_unlocks')->insert(['user_id' => $this->owner->id, 'item_id' => $items[0]->id]);
        // Another account's ownership must not exclude an otherwise locked item.
        DB::table('library_unlocks')->insert(['user_id' => User::factory()->create()->id, 'item_id' => $items[1]->id]);
        $url = '/api/horses/'.$this->horse->id.'/dashboard';
        $before = $this->getJson($url)->assertOk()->assertJsonCount(4, 'recommendations')->json('recommendations');
        foreach ([$free->id, $plus->id, $items[0]->id] as $id) {
            $this->assertNotContains($id, array_column($before, 'id'));
        }
        app(CreditLedger::class)->grant($this->owner, 10, 'adjustment');
        $purchased = $before[0]['id'];
        $this->postJson('/api/library/'.$purchased.'/unlock', ['credits' => 2])->assertOk();
        $after = $this->getJson($url)->assertOk()->assertJsonCount(4, 'recommendations')->json('recommendations');
        $this->assertNotContains($purchased, array_column($after, 'id'));
        $this->assertCount(1, array_diff(array_column($after, 'id'), array_column($before, 'id')));
        $this->getJson('/api/library/'.$purchased)->assertOk()->assertJsonPath('canRead', true);
        foreach ($items as $item) {
            DB::table('library_unlocks')->updateOrInsert(['user_id' => $this->owner->id, 'item_id' => $item->id]);
        }
        $this->getJson($url)->assertJsonCount(0, 'recommendations');
        $subscription->update(['paid_through' => now()->subMinute()]);
        $this->getJson($url)->assertJsonCount(1, 'recommendations')->assertJsonPath('recommendations.0.id', $plus->id);
        // A permanent purchase survives a later Plus-only classification.
        DB::table('library_unlocks')->insert(['user_id' => $this->owner->id, 'item_id' => $plus->id]);
        $this->getJson($url)->assertJsonCount(0, 'recommendations');
    }

    public function test_home_recommends_the_first_locked_part_of_each_series(): void
    {
        $create = fn (string $title, ?string $series, ?int $part) => LibraryItem::create([
            'title' => $title, 'slug' => Str::slug($title), 'format' => 'video',
            'credit_cost' => 1, 'published_at' => now()->subDay(),
            'series_name' => $series, 'series_part' => $part,
        ]);
        $artrose1 = $create('Wat is artrose 1/3', 'Artrose', 1);
        $artrose2 = $create('Artrose herkennen en onderzoeken 2/3', 'Artrose', 2);
        $artrose3 = $create('Omgaan met artrose klachten 3/3', 'Artrose', 3);
        $pezen1 = $create('Zwakke pezen 1/2', 'Pezen', 1);
        $pezen2 = $create('Peesherstel 2/2', 'Pezen', 2);
        $standalone = $create('Hoefzorg', null, null);
        $legacy1 = $create('Voeding 1/2', null, null);
        $legacy2 = $create('Voeding vervolg 2/2', null, null);
        $legacyNamed2 = $create('Voeding deel 2', null, null);
        $url = '/api/horses/'.$this->horse->id.'/dashboard';

        $initial = array_column($this->getJson($url)->assertOk()->json('recommendations'), 'id');
        $this->assertEqualsCanonicalizing([$artrose1->id, $pezen1->id, $standalone->id, $legacy1->id], $initial);
        foreach ([$artrose2, $artrose3, $pezen2, $legacy2, $legacyNamed2] as $later) {
            $this->assertNotContains($later->id, $initial);
        }

        DB::table('library_unlocks')->insert(['user_id' => $this->owner->id, 'item_id' => $artrose1->id]);
        $afterUnlock = array_column($this->getJson($url)->assertOk()->json('recommendations'), 'id');
        $this->assertEqualsCanonicalizing([$artrose2->id, $pezen1->id, $standalone->id, $legacy1->id], $afterUnlock);
        $this->assertNotContains($artrose3->id, $afterUnlock);
    }

    public function test_backend_calculates_progress_next_phase_and_calendar_from_dates(): void
    {
        $this->getJson('/api/horses/'.$this->horse->id.'/dashboard?timezone=Europe/Amsterdam')
            ->assertOk()->assertJsonPath('protocol.currentWeek', 2)
            ->assertJsonPath('protocol.currentDay', 14)->assertJsonPath('protocol.progressPercent', 50)
            ->assertJsonPath('protocol.phases.0.state', 'active')
            ->assertJsonPath('protocol.phases.1.state', 'preview')
            ->assertJsonPath('protocol.phases.1.accessible', true)
            ->assertJsonPath('protocol.notifications.0.type', 'next_phase')
            ->assertJsonPath('protocol.notifications.0.items.0.name', 'Herb 2')
            ->assertJsonPath('protocol.today.total', 1);
    }

    public function test_home_lists_the_protocol_in_progress_for_every_horse_sorted_by_name(): void
    {
        $template = ProtocolTemplate::create(['name' => 'Other protocol']);
        $protocolFor = fn (Horse $horse, array $attributes) => $horse->protocols()->create($attributes + [
            'protocol_template_id' => $template->id, 'title' => 'Other', 'status' => 'active',
            'published_at' => now()->subDay(), 'total_weeks' => 6, 'current_week' => 1,
        ]);
        $soon = Horse::create(['owner_id' => $this->owner->id, 'name' => 'Émile', 'weight_kg' => 500, 'status' => 'active']);
        $protocolFor($soon, ['started_at' => now()->addDays(3)->toDateString()]);
        $scheduled = Horse::create(['owner_id' => $this->owner->id, 'name' => 'Zorro', 'weight_kg' => 500, 'status' => 'active']);
        $protocolFor($scheduled, ['published_at' => now()->addWeek(), 'started_at' => now()->toDateString()]);
        $archived = Horse::create(['owner_id' => $this->owner->id, 'name' => 'Archived', 'weight_kg' => 500, 'status' => 'archived']);
        $protocolFor($archived, ['started_at' => now()->toDateString()]);
        $stranger = Horse::create(['owner_id' => User::factory()->create()->id, 'name' => 'Stranger', 'weight_kg' => 500, 'status' => 'active']);
        $protocolFor($stranger, ['started_at' => now()->toDateString()]);

        $response = $this->getJson('/api/horses/'.$this->horse->id.'/dashboard?timezone=Europe/Amsterdam')->assertOk();
        $list = $response->json('horseProtocols');

        $this->assertSame(['Émile', 'Test Horse'], array_column($list, 'horseName'), 'own active horses only, published protocols only, by name');
        $this->assertSame('Je protocol start binnenkort', $list[0]['statusLabel']);
        $this->assertSame(0, $list[0]['currentDay']);
        // The selected horse's card says exactly what its full protocol view says.
        foreach (['id', 'currentDay', 'currentWeek', 'totalWeeks', 'progressPercent', 'statusLabel', 'phaseLabel'] as $key) {
            $this->assertSame($response->json('protocol.'.$key), $list[1][$key], $key);
        }
    }

    public function test_locked_phase_content_is_redacted_from_every_dashboard_list_until_exact_boundary(): void
    {
        $this->protocol->update(['published_at' => '2026-08-15 00:00:00']);
        $this->travelTo(now()->setDate(2026, 8, 21)->setTime(23, 59, 59));
        $url = '/api/horses/'.$this->horse->id.'/dashboard?timezone=UTC';
        $locked = $this->getJson($url)->assertOk()
            ->assertJsonPath('protocol.phases.1.state', 'locked')
            ->assertJsonPath('protocol.phases.1.accessible', false)
            ->assertJsonPath('protocol.phases.1.description', 'Personal phase purpose')
            ->assertJsonCount(0, 'protocol.phases.1.supplements')
            ->json();
        // The order list deliberately covers the full protocol: product names and totals only.
        $orders = $locked['protocol']['orderItems'];
        $this->assertSame(['Herb 1', 'Herb 2'], array_column($orders, 'name'));
        foreach ($orders as $order) {
            $this->assertEmpty(array_intersect(['dosage', 'description', 'instructions'], array_keys($order)));
        }
        $this->assertStringNotContainsString('Personal', json_encode($orders));
        // Everything else stays redacted for the locked phase.
        unset($locked['protocol']['orderItems']);
        $this->assertStringNotContainsString('Herb 2', json_encode($locked, JSON_UNESCAPED_UNICODE));
        $this->travelTo(now()->setDate(2026, 8, 22)->setTime(0, 0));
        $this->getJson($url)->assertOk()
            ->assertJsonPath('protocol.phases.1.state', 'preview')
            ->assertJsonPath('protocol.phases.1.statusLabel', 'Start volgende week')
            ->assertJsonPath('protocol.phases.1.description', 'Personal phase purpose')
            ->assertJsonPath('protocol.phases.1.supplements.0.dosage', '20 g')
            ->assertJsonCount(2, 'protocol.orderItems');
    }

    public function test_other_owners_and_unpublished_protocols_are_not_exposed(): void
    {
        $other = Horse::create(['owner_id' => User::factory()->create()->id, 'name' => 'Other', 'status' => 'active']);
        $this->getJson('/api/horses/'.$other->id.'/dashboard')->assertNotFound();
        $this->protocol->update(['published_at' => null]);
        $this->getJson('/api/horses/'.$this->horse->id.'/dashboard')->assertOk()->assertJsonPath('protocol', null);
    }

    public function test_nutrition_uses_target_when_set_and_falls_back_to_current_weight(): void
    {
        $this->protocol->update(['customer_settings' => ['target_weight_kg' => 400, 'sugar' => '<6%', 'protein' => '7–10%']]);
        $response = $this->protocol->intake;
        $response->update(['intake_status' => 'submitted', 'submitted_at' => now()]);
        foreach (['huidige-bijvoeding' => [['merk' => 'Metazoa', 'product' => 'Fit', 'hoeveelheid' => '100 g'], ['merk' => 'Other', 'product' => 'Mix']], 'water-type' => ['Grondwater / bronwater']] as $field => $value) {
            $response->answers()->create(['section_id' => 'voeding', 'field_id' => $field, 'value' => json_encode($value)]);
        }
        $data = $this->getJson('/api/horses/'.$this->horse->id.'/dashboard')->assertOk();
        $data->assertJsonPath('protocol.nutrition.roughage.minimumKg', 8)
            ->assertJsonPath('protocol.nutrition.roughage.maximumKg', 12)
            ->assertJsonPath('protocol.nutrition.roughage.sugar', '<6%')
            ->assertJsonPath('protocol.nutrition.feeds.0.status', 'continue')
            ->assertJsonPath('protocol.nutrition.feeds.1.status', 'stop')
            ->assertJsonPath('protocol.nutrition.water.needsAnalysis', true);
        $key = $data->json('protocol.nutrition.feeds.1.id');
        $this->protocol->update(['customer_settings' => ['feed_overrides' => [['id' => $key, 'status' => 'continue', 'note' => 'Therapist decision']]]]);
        $this->getJson('/api/horses/'.$this->horse->id.'/dashboard')->assertOk()
            ->assertJsonPath('protocol.nutrition.roughage.minimumKg', 12)
            ->assertJsonPath('protocol.nutrition.feeds.1.status', 'continue')
            ->assertJsonPath('protocol.nutrition.feeds.1.note', 'Therapist decision');
    }

    public function test_weekly_update_persists_and_clears_only_its_protocol_reminder(): void
    {
        $url = '/api/horses/'.$this->horse->id;
        $this->protocol->update(['published_at' => now(), 'total_weeks' => 12]);
        $this->postJson($url.'/weekly-update', ['protocol_id' => $this->protocol->id, 'note' => 'Going well', 'mood' => 4, 'timezone' => 'America/New_York'])->assertOk();
        $this->getJson($url.'/dashboard')->assertOk()->assertJsonCount(1, 'protocol.notifications')
            ->assertJsonPath('protocol.notifications.0.type', 'next_phase');
        $this->assertDatabaseHas('protocol_weekly_updates', ['protocol_id' => $this->protocol->id, 'week_number' => 2, 'note' => 'Going well']);
    }

    public function test_pause_hides_weekly_update_and_rejects_an_already_open_form_until_resumed(): void
    {
        $url = '/api/horses/'.$this->horse->id;
        $this->protocol->update(['total_weeks' => 12]);
        $this->getJson($url.'/dashboard')->assertOk()
            ->assertJsonPath('protocol.notifications.0.type', 'weekly_update');
        DB::table('protocol_weekly_updates')->insert([
            'protocol_id' => $this->protocol->id, 'week_number' => 1, 'user_id' => $this->owner->id,
            'note' => 'Earlier update', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->protocol->update(['status' => 'paused']);
        $notices = $this->getJson($url.'/dashboard')->assertOk()->assertJsonPath('protocol.paused', true)
            ->assertJsonPath('protocol.statusLabel', 'Je protocol is gepauzeerd')
            ->json('protocol.notifications');
        $this->assertFalse(collect($notices)->contains('type', 'weekly_update'));
        $this->postJson($url.'/weekly-update', ['protocol_id' => $this->protocol->id, 'note' => 'Already open form'])
            ->assertUnprocessable()->assertJsonPath('message', 'Je herstelplan is gepauzeerd. Je kunt weer een weekupdate versturen zodra je plan is hervat.');
        $this->assertDatabaseHas('protocol_weekly_updates', ['protocol_id' => $this->protocol->id, 'week_number' => 1, 'note' => 'Earlier update']);
        $this->assertDatabaseMissing('protocol_weekly_updates', ['protocol_id' => $this->protocol->id, 'week_number' => 2]);
        $this->protocol->update(['status' => 'active']);
        $this->getJson($url.'/dashboard')->assertOk()->assertJsonPath('protocol.notifications.0.type', 'weekly_update');
        $this->postJson($url.'/weekly-update', ['protocol_id' => $this->protocol->id, 'note' => 'After resume'])->assertOk();
    }

    /** Started 2026-08-15 with 12 weeks; the plan has been active since 2026-08-01. */
    private function twelveWeekPlan(): string
    {
        $this->protocol->forceFill(['total_weeks' => 12, 'intake_active_periods' => [['from' => '2026-08-01', 'until' => null]]])->save();

        return '/api/horses/'.$this->horse->id;
    }

    private function openWeeklyWeek(string $url): ?int
    {
        return collect($this->getJson($url.'/dashboard')->assertOk()->json('protocol.notifications'))
            ->firstWhere('type', 'weekly_update')['week'] ?? null;
    }

    public function test_a_missed_weekly_update_stays_open_in_the_next_week_until_it_is_filled_in(): void
    {
        $url = $this->twelveWeekPlan();
        $this->travelTo(now()->setDate(2026, 8, 27)); // Day 13: week 2 has not reached day 7 yet; week 1 is open.
        $this->assertSame(1, $this->openWeeklyWeek($url));
        $this->travelTo(now()->setDate(2026, 8, 28)); // Day 14, the update day of week 2: only the latest week counts.
        $this->assertSame(2, $this->openWeeklyWeek($url));
        $this->travelTo(now()->setDate(2026, 8, 29)); // Day 15: week 3 has started, week 2 is still open.
        $this->assertSame(2, $this->openWeeklyWeek($url));
        $this->postJson($url.'/weekly-update', ['protocol_id' => $this->protocol->id, 'week' => 2, 'note' => 'Late but done'])->assertOk();
        $this->assertDatabaseHas('protocol_weekly_updates', ['protocol_id' => $this->protocol->id, 'week_number' => 2, 'note' => 'Late but done']);
        $this->assertNull($this->openWeeklyWeek($url));
        $this->postJson($url.'/weekly-update', ['protocol_id' => $this->protocol->id, 'note' => 'Again'])
            ->assertUnprocessable()->assertJsonPath('message', 'Er staat geen weekupdate open.');
    }

    public function test_after_several_missed_weeks_only_the_latest_week_is_asked_for(): void
    {
        $url = $this->twelveWeekPlan();
        $this->travelTo(now()->setDate(2026, 9, 14)); // Day 31, week 5: weeks 1 to 4 were all missed.
        $this->assertSame(4, $this->openWeeklyWeek($url));
        $this->postJson($url.'/weekly-update', ['protocol_id' => $this->protocol->id, 'week' => 3, 'note' => 'Stale form'])
            ->assertUnprocessable()->assertJsonPath('message', 'Er staat inmiddels een nieuwe weekupdate open. Je tekst staat nog klaar, dus je kunt hem opnieuw versturen.');
        $this->postJson($url.'/weekly-update', ['protocol_id' => $this->protocol->id, 'week' => 4, 'note' => 'Catching up'])->assertOk();
        $this->assertSame([4], DB::table('protocol_weekly_updates')->where('protocol_id', $this->protocol->id)->pluck('week_number')->all());
        $this->assertNull($this->openWeeklyWeek($url));
    }

    public function test_pre_migration_weekly_updates_stop_three_weeks_before_the_end_of_the_plan(): void
    {
        $url = $this->twelveWeekPlan();
        $this->travelTo(now()->setDate(2026, 10, 16)); // Day 63: the update day of week 9, the last week with an update.
        $this->assertSame(9, $this->openWeeklyWeek($url));
        $this->travelTo(now()->setDate(2026, 10, 22)); // Day 69, week 10: week 9 is still open until it is filled in.
        $this->assertSame(9, $this->openWeeklyWeek($url));
        $this->travelTo(now()->setDate(2026, 10, 23)); // Day 70: the evaluation opens, and an unfilled week 9 lapses.
        $this->assertNull($this->openWeeklyWeek($url));
        $this->postJson($url.'/weekly-update', ['protocol_id' => $this->protocol->id, 'note' => 'Too late'])->assertUnprocessable();
        $this->travelTo(now()->setDate(2026, 11, 6)); // Day 84, the update day of week 12: no update, the evaluation follows.
        $this->assertNull($this->openWeeklyWeek($url));
        $this->assertDatabaseCount('protocol_weekly_updates', 0);
    }

    #[TestWith(['completed', 404])]
    #[TestWith(['archived', 404])]
    #[TestWith(['draft', 404])]
    #[TestWith(['paused', 422])]
    public function test_weekly_updates_skip_inactive_weeks_after_reopening(string $status, int $inactiveResponse): void
    {
        $url = $this->twelveWeekPlan();
        $save = ['protocol_id' => $this->protocol->id, 'note' => 'Owner update'];
        $this->travelTo(now()->setDate(2026, 9, 9)); // Mid-week 4, before its update day.
        $this->getJson('/api/weekly-updates')->assertOk()->assertJsonPath('weeklyUpdates.0.week', 3);
        $this->protocol->update(['status' => $status]);
        $this->getJson('/api/weekly-updates')->assertOk()->assertJsonCount(0, 'weeklyUpdates');
        $this->postJson($url.'/weekly-update', $save + ['week' => 3])->assertStatus($inactiveResponse);

        $this->travelTo(now()->setDate(2026, 9, 20)); // Week 5's update day fell inside the gap.
        $this->protocol->refresh()->update(['status' => 'active']);
        $this->assertNull($this->openWeeklyWeek($url));
        $this->getJson('/api/weekly-updates')->assertOk()->assertJsonCount(0, 'weeklyUpdates');
        $this->postJson($url.'/weekly-update', $save + ['week' => 5])->assertUnprocessable();
        $this->assertDatabaseCount('protocol_weekly_updates', 0);

        $this->travelTo(now()->setDate(2026, 9, 25));
        $this->getJson('/api/weekly-updates')->assertOk()->assertJsonPath('weeklyUpdates.0.week', 6);
        $this->postJson($url.'/weekly-update', $save + ['week' => 6])->assertOk();
        $this->assertDatabaseHas('protocol_weekly_updates', ['protocol_id' => $this->protocol->id, 'week_number' => 6]);
    }

    #[TestWith([28, 30])]
    #[TestWith([26, 28])]
    #[TestWith([28, 28])]
    public function test_weekly_update_counts_both_status_transition_days(int $pauseDay, int $resumeDay): void
    {
        $url = $this->twelveWeekPlan();
        $this->travelTo(now()->setDate(2026, 8, $pauseDay));
        $this->protocol->update(['status' => 'paused']);
        $this->travelTo(now()->setDate(2026, 8, $resumeDay));
        $this->protocol->refresh()->update(['status' => 'active']);
        $this->assertSame(2, $this->openWeeklyWeek($url)); // Week 2 was due August 28.
    }

    public function test_weekly_update_honors_known_closures_on_a_plan_without_active_periods(): void
    {
        $url = $this->twelveWeekPlan();
        $this->protocol->forceFill(['intake_active_periods' => null])->save();
        $this->assertSame(2, $this->openWeeklyWeek($url));
        $this->protocol->forceFill(['closed_periods' => [['after' => '2026-08-20', 'before' => '2026-08-30']]])->save();
        $this->travelTo(now()->setDate(2026, 8, 31));
        $this->assertNull($this->openWeeklyWeek($url));
    }

    #[TestWith([17, 9])]
    #[TestWith([10, null])]
    public function test_pre_migration_final_weekly_update_checks_its_original_due_date_after_a_long_pause(int $pauseDay, ?int $expected): void
    {
        $url = $this->twelveWeekPlan();
        $this->travelTo(now()->setDate(2026, 10, $pauseDay));
        $this->protocol->update(['status' => 'paused']);
        $this->travelTo(now()->setDate(2026, 10, 28));
        $this->protocol->refresh()->update(['status' => 'active']);
        $this->travelTo(now()->setDate(2026, 10, 29)); // Week 9 was due October 16; the pause moved the evaluation past today.
        $this->assertSame($expected, $this->openWeeklyWeek($url));
    }

    public function test_open_weekly_updates_list_every_horse_of_the_owner_by_name(): void
    {
        $this->twelveWeekPlan();
        $other = Horse::create(['owner_id' => $this->owner->id, 'name' => 'Alpha', 'weight_kg' => 500, 'status' => 'active']);
        $plan = $other->protocols()->create(['title' => 'Alpha plan', 'status' => 'active', 'published_at' => now()->subDay(),
            'started_at' => '2026-08-15', 'total_weeks' => 12, 'current_week' => 1]);
        $stranger = Horse::create(['owner_id' => User::factory()->create()->id, 'name' => 'Not mine', 'weight_kg' => 500, 'status' => 'active']);
        $stranger->protocols()->create(['title' => 'Other plan', 'status' => 'active', 'published_at' => now()->subDay(),
            'started_at' => '2026-08-15', 'total_weeks' => 12, 'current_week' => 1]);
        $this->getJson('/api/weekly-updates?timezone=Europe/Amsterdam')->assertOk()->assertExactJson(['weeklyUpdates' => [
            ['horseId' => $other->id, 'horseName' => 'Alpha', 'protocolId' => $plan->id, 'week' => 2],
            ['horseId' => $this->horse->id, 'horseName' => 'Test Horse', 'protocolId' => $this->protocol->id, 'week' => 2],
        ]]);
        $this->postJson('/api/horses/'.$other->id.'/weekly-update', ['protocol_id' => $plan->id, 'week' => 2, 'note' => 'Fine'])->assertOk();
        $this->getJson('/api/weekly-updates')->assertOk()->assertJsonCount(1, 'weeklyUpdates')
            ->assertJsonPath('weeklyUpdates.0.horseName', 'Test Horse');
        $this->protocol->update(['status' => 'paused']);
        $this->getJson('/api/weekly-updates')->assertOk()->assertJsonCount(0, 'weeklyUpdates');
    }

    public function test_future_and_finished_protocols_do_not_offer_daily_actions_or_reminders(): void
    {
        foreach (['2026-09-15' => 0, '2026-07-01' => 100] as $start => $progress) {
            $this->protocol->update(['started_at' => $start]);
            $this->getJson('/api/horses/'.$this->horse->id.'/dashboard')->assertOk()
                ->assertJsonPath('protocol.progressPercent', $progress)
                ->assertJsonCount(0, 'protocol.today.items')->assertJsonCount(0, 'protocol.notifications');
        }
    }

    public function test_management_hides_empty_groups_and_internal_metadata_and_limits_analysis(): void
    {
        $source = ManagementAdvies::create(['title' => 'Gebitscontrole', 'description' => 'Instructie']);
        $this->protocol->managementAdviezen()->create(['management_advies_id' => $source->id, 'title' => $source->title, 'description' => $source->description]);
        $this->protocol->update(['customer_settings' => ['management' => [['id' => $source->id, 'category' => 'care', 'action' => 'avoid', 'note' => 'Persoonlijk', 'frequency' => 'Jaarlijks']]]]);
        $this->protocol->analysis()->create([
            'cause' => 'Original internal notes must not be used as a customer summary.',
            'summary' => 'Personal explanation',
            'expectation_follow_up' => "Evaluate progress in two weeks.\nDiscuss the next steps together.",
            'focus_points' => collect(range(1, 4))->map(fn ($i) => ['title' => 'Personal focus '.$i, 'body' => 'Personal goal.'])->all(),
            'observations' => ['Personal observation.'],
        ]);
        $this->getJson('/api/horses/'.$this->horse->id.'/dashboard')->assertOk()
            ->assertJsonCount(1, 'protocol.management')->assertJsonPath('protocol.management.0.id', 'care')
            ->assertJsonPath('protocol.management.0.items.0.action', 'avoid')->assertJsonPath('protocol.management.0.items.0.note', 'Persoonlijk')
            ->assertJsonPath('protocol.analysis.summary', 'Personal explanation')->assertJsonCount(4, 'protocol.analysis.priorities')
            ->assertJsonPath('protocol.analysis.priorities.3.title', 'Personal focus 4')
            ->assertJsonPath('protocol.analysis.observations.0', 'Personal observation.')
            ->assertJsonPath('protocol.analysis.expectationFollowUp', "Evaluate progress in two weeks.\nDiscuss the next steps together.")
            ->assertJsonMissingPath('protocol.analysis.priorities.0.icon_key');
    }

    public function test_legacy_analysis_is_not_automatically_rewritten_or_presented_as_compact_analysis(): void
    {
        $analysis = $this->protocol->analysis()->create(['cause' => 'Legacy long analysis.']);
        $analysis->advice()->create(['title' => 'Voeding', 'body' => 'Legacy advice.', 'icon_key' => 'leaf', 'order' => 0]);
        $this->getJson('/api/horses/'.$this->horse->id.'/dashboard')->assertOk()->assertJsonPath('protocol.analysis', null);
        $this->assertSame('Legacy long analysis.', $analysis->fresh()->cause);
        $this->assertSame(1, $analysis->advice()->count());
    }

    public function test_care_sources_only_include_selected_advice_from_this_horses_current_publication(): void
    {
        $environment = ManagementAdvies::create(['title' => 'Voerplekken', 'description' => 'Verdeel de voerplekken.']);
        $physical = ManagementAdvies::create(['title' => 'Hoefverzorging', 'description' => 'Persoonlijke hoefverzorging.']);
        $research = ManagementAdvies::create(['title' => 'Mestonderzoek', 'description' => 'Laat mest onderzoeken.']);
        foreach ([$environment, $physical, $research] as $source) {
            $this->protocol->managementAdviezen()->create(['management_advies_id' => $source->id, 'title' => $source->title, 'description' => $source->description]);
        }
        $movement = BewegingAdvies::create(['title' => 'Rustig stappen', 'description' => 'Tweemaal per dag 10 minuten. Niet draven tijdens herstel.']);
        $selectedMovement = $this->protocol->bewegingAdviezen()->create(['beweging_advies_id' => $movement->id, 'title' => $movement->title, 'description' => $movement->description]);
        $unused = ManagementAdvies::create(['title' => 'Niet geselecteerd', 'description' => 'Alleen in de catalogus.']);
        BewegingAdvies::create(['title' => 'Niet geselecteerde beweging', 'description' => 'Alleen in de catalogus.']);
        $this->protocol->update(['customer_settings' => ['management' => [
            ['id' => $unused->id, 'category' => 'care', 'action' => 'do', 'instruction' => 'Achtergebleven instelling voor uitgeschakeld advies.'],
            ['id' => $environment->id, 'category' => 'environment', 'action' => 'avoid', 'instruction' => 'Geen voerplekken op het gras.', 'note' => 'Tot de evaluatie.', 'frequency' => 'Tijdens dit protocol'],
        ]]]);

        $otherHorse = Horse::create(['owner_id' => $this->owner->id, 'name' => 'Tweede paard', 'status' => 'active']);
        foreach ([
            ['horse_id' => $otherHorse->id],
            ['published_at' => null, 'status' => 'draft'],
            ['published_at' => now()->addDay(), 'status' => 'paused'],
            ['published_at' => now()->subDays(2), 'status' => 'completed'],
            ['status' => 'paused'],
        ] as $attributes) {
            $excluded = $this->protocol->replicate()->fill($attributes);
            $excluded->save();
            $excluded->managementAdviezen()->create(['management_advies_id' => $unused->id, 'title' => 'Advies buiten actief protocol', 'description' => 'Mag niet in Zorg verschijnen.']);
            $excluded->bewegingAdviezen()->create(['beweging_advies_id' => $movement->id, 'title' => 'Beweging buiten actief protocol', 'description' => 'Mag niet in Zorg verschijnen.']);
        }

        $response = $this->getJson('/api/horses/'.$this->horse->id.'/dashboard')->assertOk()
            ->assertJsonPath('protocol.id', $this->protocol->id)
            ->assertJsonCount(3, 'protocol.management')
            ->assertJsonPath('protocol.management.0.id', 'environment')
            ->assertJsonCount(1, 'protocol.management.0.items')
            ->assertJsonPath('protocol.management.0.items.0.description', 'Geen voerplekken op het gras.')
            ->assertJsonPath('protocol.management.0.items.0.action', 'avoid')
            ->assertJsonPath('protocol.management.0.items.0.note', 'Tot de evaluatie.')
            ->assertJsonPath('protocol.management.0.items.0.frequency', 'Tijdens dit protocol')
            ->assertJsonPath('protocol.management.1.id', 'care')
            ->assertJsonPath('protocol.management.1.items.0.title', 'Hoefverzorging')
            ->assertJsonPath('protocol.management.2.id', 'monitoring')
            ->assertJsonPath('protocol.management.2.items.0.title', 'Mestonderzoek')
            ->assertJsonCount(1, 'protocol.movement')
            ->assertJsonPath('protocol.movement.0.description', $movement->description);
        $response->assertJsonMissing(['title' => 'Niet geselecteerd'])
            ->assertJsonMissing(['title' => 'Advies buiten actief protocol'])
            ->assertJsonMissing(['title' => 'Beweging buiten actief protocol']);

        // Removing a selection must immediately remove it from the next dashboard response.
        $selectedMovement->delete();
        $this->protocol->managementAdviezen()->delete();
        $this->getJson('/api/horses/'.$this->horse->id.'/dashboard')->assertOk()
            ->assertJsonCount(0, 'protocol.management')->assertJsonCount(0, 'protocol.movement');
    }

    public function test_home_uses_current_account_credits_unlocks_season_and_subscription(): void
    {
        $this->protocol->update(['published_at' => null]);
        $item = LibraryItem::create(['slug' => 'hooianalyse', 'title' => 'Hay analysis', 'format' => 'article', 'published_at' => now()->subDay()]);
        app(CreditLedger::class)->grant($this->owner, 9, 'adjustment');
        DB::table('library_unlocks')->insert(['user_id' => $this->owner->id, 'item_id' => $item->id]);
        SeasonalTip::create(['month' => 'augustus', 'month_order' => 8, 'body' => 'Managed seasonal text', 'active' => true, 'cta_item_id' => $item->id]);
        SeasonalTip::create(['month' => 'juli', 'month_order' => 7, 'body' => 'Outdated text', 'active' => true]);
        $this->getJson('/api/horses/'.$this->horse->id.'/dashboard')->assertOk()->assertJsonPath('variant', 'basic')
            ->assertJsonPath('credits', 9)->assertJsonPath('showPlusUpsell', false)
            ->assertJsonPath('seasonalTip.body', 'Managed seasonal text')->assertJsonCount(0, 'recommendations')->assertJsonPath('seasonalTip.item.id', $item->id);
        $plan = Plan::create(['slug' => 'plus', 'label' => 'Plus', 'name' => 'Plus', 'price_cents' => 100, 'currency' => 'EUR', 'interval' => 'month']);
        $plan->benefits()->create(['label' => 'Persoonlijk protocol', 'order' => 1]);
        $this->getJson('/api/horses/'.$this->horse->id.'/dashboard')->assertOk()
            ->assertJsonPath('plusOffer', null);
        $this->owner->subscriptions()->create(['plan_id' => $plan->id, 'status' => 'active', 'price_cents' => 100, 'currency' => 'EUR', 'interval' => 'month']);
        $this->getJson('/api/horses/'.$this->horse->id.'/dashboard')->assertOk()->assertJsonPath('variant', 'plus')
            ->assertJsonPath('protocol', null)->assertJsonPath('showPlusUpsell', false);
    }

    public function test_day_states_follow_protocol_schedule_and_do_not_mix_horses(): void
    {
        $supplement = $this->protocol->phases()->first()->supplements()->first();
        $this->horse->supplementIntakes()->create(['protocol_phase_supplement_id' => $supplement->id, 'date' => '2026-08-28', 'done' => true]);
        $result = $this->getJson('/api/horses/'.$this->horse->id.'/dashboard?month=2026-08')->assertOk()
            ->assertJsonPath('protocol.today.percentage', 100);
        $cells = collect($result->json('protocol.calendar.cells'))->filter()->keyBy('date');
        $this->assertSame('complete', $cells['2026-08-28']['state']);
        $this->assertSame('default', $cells['2026-08-14']['state']);
        $this->assertSame('missed', $cells['2026-08-27']['state']);
        $this->assertSame('default', $cells['2026-08-29']['state']);
    }

    public function test_invalid_calendar_parameters_and_missing_authentication_are_rejected(): void
    {
        $this->getJson('/api/horses/'.$this->horse->id.'/dashboard?month=not-a-month')->assertUnprocessable();
        $this->getJson('/api/horses/'.$this->horse->id.'/dashboard?timezone=not-a-zone')->assertUnprocessable();
        $this->app->bind(AuthenticatePowerSyncJwt::class, fn () => new AuthenticatePowerSyncJwt);
        $this->getJson('/api/horses/'.$this->horse->id.'/dashboard')->assertUnauthorized();
    }

    public function test_seasonal_tip_exposes_stable_identity_managed_title_intro_and_content_link(): void
    {
        $item = LibraryItem::create(['slug' => 'season-tip-article', 'title' => 'Gekoppeld artikel', 'format' => 'article', 'published_at' => now()->subDay()]);
        $tip = SeasonalTip::create(['title' => 'Persoonlijke seizoenstip', 'month' => 'nazomer', 'month_order' => 8,
            'body' => str_repeat('Praktische introductie uit het beheer. ', 12), 'active' => true, 'cta_item_id' => $item->id]);
        $response = $this->getJson('/api/horses/'.$this->horse->id.'/dashboard')->assertOk()
            ->assertJsonPath('seasonalTip.id', $tip->id)
            ->assertJsonPath('seasonalTip.title', $tip->title)
            ->assertJsonPath('seasonalTip.month', 'nazomer')
            ->assertJsonPath('seasonalTip.item.id', $item->id);
        $this->assertLessThanOrEqual(183, mb_strlen($response->json('seasonalTip.intro')));
        $this->assertStringStartsWith('Praktische introductie uit het beheer.', $response->json('seasonalTip.intro'));
        $tip->update(['title' => 'Bewerkte titel']);
        $this->getJson('/api/horses/'.$this->horse->id.'/dashboard')->assertOk()
            ->assertJsonPath('seasonalTip.id', $tip->id)->assertJsonPath('seasonalTip.title', 'Bewerkte titel');
    }

    public function test_dated_seasonal_content_takes_precedence_over_the_monthly_fallback(): void
    {
        SeasonalTip::create(['month' => 'augustus', 'month_order' => 8, 'body' => 'Monthly fallback', 'active' => true]);
        SeasonalTip::create(['title' => 'Current seasonal title', 'month' => 'nazomer', 'month_order' => 8,
            'body' => 'Current dated tip', 'active' => true, 'active_from' => '2026-08-25', 'active_to' => '2026-09-05']);
        $this->getJson('/api/horses/'.$this->horse->id.'/dashboard')->assertOk()
            ->assertJsonPath('seasonalTip.title', 'Current seasonal title')->assertJsonPath('seasonalTip.body', 'Current dated tip');
    }
}
