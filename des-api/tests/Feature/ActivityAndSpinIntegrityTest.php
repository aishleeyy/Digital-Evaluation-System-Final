<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\ReportController;
use App\Models\{Evaluation, Event, EventDay, GameSession, Participant, Prize, User};
use App\Services\PrizeInventory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use ReflectionMethod;
use Tests\TestCase;

class ActivityAndSpinIntegrityTest extends TestCase
{
    use RefreshDatabase;

    private function event(): Event
    {
        $event = Event::create([
            'name' => 'Inventory and audit test', 'status' => 'active',
            'start_date' => now()->toDateString(), 'end_date' => now()->toDateString(),
            'system_status' => Event::SYSTEM_LIVE, 'is_live' => true,
        ]);
        EventDay::create([
            'event_id' => $event->id, 'day_number' => 1,
            'event_date' => now('Asia/Manila')->toDateString(), 'status' => 'OPEN',
        ]);
        return $event;
    }

    private function makeSpinSession(Event $event, string $code): GameSession
    {
        $participant = Participant::create(['event_id' => $event->id, 'participant_code' => $code]);
        $evaluation = Evaluation::create(['participant_id' => $participant->id]);
        return GameSession::create([
            'participant_id' => $participant->id, 'evaluation_id' => $evaluation->id,
            'prize_code' => 'SPIN-'.$code,
        ]);
    }

    private function report(int $eventId)
    {
        return (new ReflectionMethod(ReportController::class, 'activityReport'))
            ->invoke(app(ReportController::class), $eventId, null);
    }

    public function test_last_unit_keeps_its_wheel_slot_and_repeat_requests_do_not_reserve_again(): void
    {
        $event = $this->event();
        $session = $this->makeSpinSession($event, 'LAST01');
        $prize = Prize::create([
            'event_id' => $event->id, 'event_day_id' => $event->eventDays()->value('id'), 'name' => 'Last gift', 'type' => Prize::TYPE_ACTUAL,
            'initial_inventory' => 1, 'current_inventory' => 1, 'is_active' => true,
        ]);
        $headers = $this->participantSessionHeaders($session->participant);
        $this->withHeaders($headers)->getJson('/api/spin/status?code=SPIN-LAST01')
            ->assertOk()->assertJsonCount(1, 'wheel_choices');
        $this->withHeaders($headers)->postJson('/api/spin', ['code' => 'SPIN-LAST01'])
            ->assertOk()->assertJsonPath('winning_slot', 1)
            ->assertJsonPath('wheel_choices.0.prize_id', $prize->id)
            ->assertJsonPath('wheel_choices.0.label', 'Last gift');
        $this->assertSame(0, $prize->fresh()->current_inventory);
        $this->postJson('/api/spin', ['code' => 'SPIN-LAST01'])
            ->assertOk()->assertJsonPath('already_spun', true);
        $this->assertDatabaseCount('prize_releases', 1);
        $this->assertDatabaseHas('activity_logs', [
            'subject_type' => 'GameSession', 'subject_id' => $session->id,
            'action' => 'updated', 'actor_label' => 'LAST01',
        ]);
        $this->assertDatabaseHas('activity_logs', [
            'subject_type' => 'API', 'action' => 'operation_completed', 'actor_label' => 'LAST01',
        ]);
    }

    public function test_a_stale_wheel_is_replaced_with_the_layout_used_for_the_draw(): void
    {
        $event = $this->event();
        $session = $this->makeSpinSession($event, 'STALE01');
        $gift = Prize::create(['event_id' => $event->id, 'event_day_id' => $event->eventDays()->value('id'), 'name' => 'Gift',
            'initial_inventory' => 1, 'current_inventory' => 1, 'is_active' => true]);
        $thanks = Prize::create(['event_id' => $event->id, 'event_day_id' => $event->eventDays()->value('id'), 'name' => 'Thank You',
            'type' => Prize::TYPE_THANK_YOU, 'initial_inventory' => 1,
            'current_inventory' => 1, 'is_active' => true]);
        $this->withHeaders($this->participantSessionHeaders($session->participant))
            ->getJson('/api/spin/status?code=SPIN-STALE01')->assertJsonCount(2, 'wheel_choices');
        $gift->update(['current_inventory' => 0]);
        $this->postJson('/api/spin', ['code' => 'SPIN-STALE01'])->assertOk()
            ->assertJsonCount(1, 'wheel_choices')->assertJsonPath('winning_slot', 1)
            ->assertJsonPath('wheel_choices.0.prize_id', $thanks->id);
    }

    public function test_spin_checks_the_participants_own_event(): void
    {
        $this->event();
        $closed = Event::create(['name' => 'Closed event', 'status' => 'inactive',
            'start_date' => now()->toDateString(), 'end_date' => now()->toDateString(),
            'system_status' => Event::SYSTEM_STOPPED, 'is_live' => false]);
        $session = $this->makeSpinSession($closed, 'CLOSED01');
        $this->withHeaders($this->participantSessionHeaders($session->participant))
            ->postJson('/api/spin', ['code' => 'SPIN-CLOSED01'])->assertForbidden();
        $this->assertFalse($session->fresh()->wheel_spun);
    }

    public function test_inventory_odds_change_after_every_draw_using_configured_weights(): void
    {
        $event = $this->event();
        $gift = Prize::create(['event_id' => $event->id, 'event_day_id' => $event->eventDays()->value('id'), 'name' => 'Gift',
            'initial_inventory' => 1, 'current_inventory' => 1, 'is_active' => true,
            'probability_weight' => 2]);
        $thanks = Prize::create(['event_id' => $event->id, 'event_day_id' => $event->eventDays()->value('id'), 'name' => 'Thank You',
            'type' => Prize::TYPE_THANK_YOU, 'initial_inventory' => 3,
            'current_inventory' => 3, 'is_active' => true, 'probability_weight' => 1]);
        $inventory = app(PrizeInventory::class);
        $this->assertEquals(40.0, $inventory->probabilities($inventory->available($event->id))[$gift->id]);
        $thanks->decrement('current_inventory');
        $this->assertEquals(50.0, $inventory->probabilities($inventory->available($event->id))[$gift->id]);
        $draws = [];
        while (($available = $inventory->available($event->id))->isNotEmpty()) {
            $chosen = $inventory->draw($available);
            $draws[] = $chosen->id;
            $chosen->decrement('current_inventory');
        }
        $this->assertEqualsCanonicalizing([$gift->id, $thanks->id, $thanks->id], $draws);
        $this->assertSame(0.0, ($inventory->probabilities($inventory->available($event->id))[$gift->id] ?? 0.0));
    }

    public function test_report_preserves_admin_snapshot_and_resolves_legacy_names_without_inventing_actors(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'name' => 'Original Admin']);
        Sanctum::actingAs($admin);
        $event = $this->event();
        $admin->update(['name' => 'Renamed Admin']);
        DB::table('activity_logs')->insert([
            ['event_id' => $event->id, 'admin_id' => $admin->id, 'action' => 'legacy',
                'subject_type' => 'Event', 'subject_id' => $event->id, 'created_at' => now()],
            ['event_id' => $event->id, 'admin_id' => null, 'action' => 'restored',
                'subject_type' => 'Booth', 'subject_id' => 1, 'created_at' => now()],
        ]);
        $rows = $this->report($event->id);
        $this->assertSame('Original Admin', $rows->first(fn ($row) => $row['Action'] === 'created' && $row['Record'] === 'Event #'.$event->id)['Actor']);
        $this->assertSame('Renamed Admin', $rows->firstWhere('Action', 'legacy')['Actor']);
        $this->assertSame('System / actor not recorded', $rows->firstWhere('Action', 'restored')['Actor']);
    }

    public function test_invalid_participant_session_does_not_impersonate_the_claimed_actor(): void
    {
        $event = $this->event();
        $this->makeSpinSession($event, 'VICTIM01');
        $this->withHeader('X-Participant-Session', 'invalid')->postJson('/api/spin', ['code' => 'SPIN-VICTIM01'])
            ->assertUnauthorized();
        $this->assertDatabaseHas('activity_logs', [
            'subject_type' => 'API', 'action' => 'operation_rejected',
            'actor_label' => 'Unauthenticated / system',
        ]);
        $this->assertFalse(DB::table('activity_logs')->where('actor_label', 'VICTIM01')->exists());
    }
}
