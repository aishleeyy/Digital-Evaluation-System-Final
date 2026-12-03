<?php

namespace Tests\Feature;

use App\Models\{Evaluation, Event, EventDay, GameSession, Participant, Prize, User};
use App\Services\PrizeInventory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WeightedPrizeInventoryTest extends TestCase
{
    use RefreshDatabase;

    private function setupPool(): array
    {
        $event = Event::create(['name' => 'Weighted inventory', 'status' => 'active',
            'start_date' => now()->toDateString(), 'end_date' => now()->toDateString(),
            'system_status' => Event::SYSTEM_LIVE, 'is_live' => true]);
        $day = EventDay::create(['event_id' => $event->id, 'day_number' => 1,
            'event_date' => now('Asia/Manila')->toDateString(), 'status' => 'OPEN']);
        return [$event, $day];
    }

    private function prize(Event $event, EventDay $day, array $overrides = []): Prize
    {
        return Prize::create(array_replace(['event_id' => $event->id, 'event_day_id' => $day->id,
            'name' => 'Bookmark', 'type' => 'actual', 'value_tier' => 'Consolation',
            'initial_inventory' => 10, 'current_inventory' => 10, 'probability_weight' => 8,
            'is_active' => true], $overrides));
    }

    public function test_equal_quantities_different_weights_inventory_and_status_recalculate_odds(): void
    {
        [$event, $day] = $this->setupPool();
        $inventory = app(PrizeInventory::class);
        $grand = $this->prize($event, $day, ['name' => '₱500', 'value_tier' => 'Grand Prize', 'probability_weight' => 1]);
        $bookmark = $this->prize($event, $day, ['probability_weight' => 4]);
        $odds = fn () => $inventory->probabilities(Prize::where('event_id', $event->id)->get());
        $this->assertEquals([$grand->id => 20, $bookmark->id => 80], $odds());
        $bookmark->update(['current_inventory' => 5]);
        $this->assertEquals([$grand->id => 33.3333, $bookmark->id => 66.6667], $odds());
        $grand->update(['is_active' => false]);
        $this->assertEquals([$grand->id => 0, $bookmark->id => 100], $odds());
        $this->assertSame([$bookmark->id], $inventory->available($event->id, false, $day->id)->modelKeys());
        $bookmark->update(['current_inventory' => 0]);
        $this->assertEquals([$grand->id => 0, $bookmark->id => 0], $odds());
        $this->assertTrue($inventory->available($event->id)->isEmpty());
    }

    public function test_display_rounding_totals_one_hundred_per_day_and_draw_uses_weighted_ticket_boundaries(): void
    {
        [$event, $day] = $this->setupPool();
        $a = $this->prize($event, $day, ['current_inventory' => 1, 'probability_weight' => 1]);
        $b = $this->prize($event, $day, ['current_inventory' => 1, 'probability_weight' => 2]);
        $c = $this->prize($event, $day, ['current_inventory' => 1, 'probability_weight' => 3]);
        $otherDay = EventDay::create(['event_id' => $event->id, 'day_number' => 2, 'event_date' => now()->addDay()->toDateString(), 'status' => 'UPCOMING']);
        $other = $this->prize($event, $otherDay);
        $inventory = app(PrizeInventory::class);
        $odds = $inventory->probabilities(collect([$a, $b, $c, $other]));
        $this->assertEquals(100, $odds[$a->id] + $odds[$b->id] + $odds[$c->id]);
        $this->assertEquals(100, $odds[$other->id]);
        $this->assertSame(6, collect([$a, $b, $c])->sum(fn ($p) => $inventory->tickets($p)));
        $wins = [];
        for ($ticket = 1; $ticket <= 6; $ticket++) {
            $picker = $this->getMockBuilder(PrizeInventory::class)->onlyMethods(['randomTicket'])->getMock();
            $picker->expects($this->once())->method('randomTicket')->with(6)->willReturn($ticket);
            $id = $picker->draw(collect([$a, $b, $c]))->id;
            $wins[$id] = ($wins[$id] ?? 0) + 1;
        }
        $this->assertSame([$a->id => 1, $b->id => 2, $c->id => 3], $wins);
        // A single eligible weighted outcome must always win, even with excluded rows present.
        $a->is_active = false;
        $b->current_inventory = 0;
        for ($i = 0; $i < 10; $i++) $this->assertSame($c->id, $inventory->draw(collect([$a, $b, $c]))->id);
        $this->expectException(\LogicException::class);
        $inventory->draw(collect([$a, $b]));
    }

    public function test_admin_edits_weights_tiers_and_preview_values_recalculate_without_changing_draw_history(): void
    {
        [$event, $day] = $this->setupPool();
        $prize = $this->prize($event, $day, ['current_inventory' => 2]);
        $participant = Participant::create(['event_id' => $event->id, 'participant_code' => 'WEIGHTED']);
        $evaluation = Evaluation::create(['participant_id' => $participant->id]);
        $session = GameSession::create(['participant_id' => $participant->id, 'evaluation_id' => $evaluation->id, 'prize_code' => 'WEIGHTED-SPIN']);
        $headers = $this->participantSessionHeaders($participant);
        $response = $this->withHeaders($headers)->postJson('/api/spin', ['code' => $session->prize_code])->assertOk();
        $response->assertJsonPath('wheel_choices.'.($response->json('winning_slot') - 1).'.prize_id', $prize->id);
        $draw = DB::table('prize_draws')->where('game_session_id', $session->id)->first();
        $config = json_decode($draw->probability_configuration, true);
        $this->assertSame($day->id, $draw->event_day_id);
        $this->assertSame(2, $config['pool'][0]['remaining_quantity']);
        $this->assertSame(8, $config['pool'][0]['weight']);
        $this->assertSame(16, $config['total_tickets']);
        $this->assertNotNull($draw->drawn_at);
        $this->postJson('/api/spin', ['code' => $session->prize_code])->assertOk()->assertJsonPath('already_spun', true);
        $this->assertSame(1, $prize->fresh()->current_inventory);
        $this->assertDatabaseCount('prize_draws', 1);
        Sanctum::actingAs(User::factory()->create(['is_admin' => true]));
        $payload = ['event_id' => $event->id, 'event_day_id' => $day->id, 'name' => 'Updated gift', 'type' => 'actual',
            'initial_inventory' => 10, 'current_inventory' => 5, 'probability_weight' => 2, 'value_tier' => 'High Value', 'expected_current_inventory' => 1];
        $this->putJson('/api/admin/prizes/'.$prize->id, $payload)->assertOk()->assertJsonPath('probability_weight', 2)->assertJsonPath('value_tier', 'High Value');
        $this->prize($event, $day, ['current_inventory' => 5, 'probability_weight' => 6]);
        $this->getJson('/api/admin/prizes?event_id='.$event->id.'&event_day_id='.$day->id)->assertOk()
            ->assertJsonPath('0.probability_percent', 25)->assertJsonPath('0.claimed', 1)->assertJsonPath('1.probability_percent', 75);
        $this->assertSame($draw->probability_configuration, DB::table('prize_draws')->value('probability_configuration'));
        $this->assertSame('Bookmark', DB::table('prize_draws')->value('prize_name'));
        $this->putJson('/api/admin/prizes/'.$prize->id, array_replace($payload, ['probability_weight' => 0]))->assertUnprocessable();
        $this->putJson('/api/admin/prizes/'.$prize->id, array_replace($payload, ['value_tier' => 'Invalid']))->assertUnprocessable();
    }

    public function test_empty_pool_leaves_participant_eligible_without_a_deduction_or_draw_record(): void
    {
        [$event, $day] = $this->setupPool();
        $this->prize($event, $day, ['current_inventory' => 0]);
        $this->prize($event, $day, ['is_active' => false]);
        $participant = Participant::create(['event_id' => $event->id, 'participant_code' => 'EMPTY']);
        $evaluation = Evaluation::create(['participant_id' => $participant->id]);
        $session = GameSession::create(['participant_id' => $participant->id, 'evaluation_id' => $evaluation->id, 'prize_code' => 'EMPTY-SPIN']);
        $this->withHeaders($this->participantSessionHeaders($participant))->postJson('/api/spin', ['code' => $session->prize_code])->assertStatus(409);
        $this->assertFalse($session->fresh()->wheel_spun);
        $this->assertDatabaseCount('prize_draws', 0);
        $this->assertDatabaseCount('prize_releases', 0);
    }

    public function test_a_failed_audit_insert_rolls_back_inventory_and_session_updates(): void
    {
        [$event, $day] = $this->setupPool();
        $prize = $this->prize($event, $day, ['current_inventory' => 1]);
        $participant = Participant::create(['event_id' => $event->id, 'participant_code' => 'ROLLBACK']);
        $evaluation = Evaluation::create(['participant_id' => $participant->id]);
        $session = GameSession::create(['participant_id' => $participant->id, 'evaluation_id' => $evaluation->id, 'prize_code' => 'ROLLBACK-SPIN']);
        DB::unprepared("CREATE TRIGGER reject_draw BEFORE INSERT ON prize_draws BEGIN SELECT RAISE(ABORT, 'simulated audit failure'); END");
        $this->withHeaders($this->participantSessionHeaders($participant))
            ->postJson('/api/spin', ['code' => $session->prize_code])->assertStatus(500);
        $this->assertSame(1, $prize->fresh()->current_inventory);
        $this->assertFalse($session->fresh()->wheel_spun);
        $this->assertDatabaseCount('prize_draws', 0);
        $this->assertDatabaseCount('prize_releases', 0);
        DB::unprepared('DROP TRIGGER reject_draw');
    }

    public function test_default_weights_for_requested_prizes(): void
    {
        $names = ['₱500', '₱100', '₱50', '₱20', 'Bookmark', 'Thank You'];
        $this->assertSame([1, 2, 4, 6, 8, 10], array_map(fn ($name) => PrizeInventory::defaults($name, 'actual')['probability_weight'], $names));
    }
}
