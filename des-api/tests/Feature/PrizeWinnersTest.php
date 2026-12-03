<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Evaluation;
use App\Models\GameSession;
use App\Models\Participant;
use App\Models\Prize;
use App\Models\PrizeRelease;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PrizeWinnersTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_view_physical_prize_winners_and_release_status(): void
    {
        Sanctum::actingAs(User::factory()->create(['is_admin' => true]));
        $event = Event::create([
            'name' => 'Prize Winners Test',
            'venue' => 'Test Venue',
            'start_date' => '2026-08-29',
            'end_date' => '2026-08-29',
            'status' => 'active',
        ]);
        $participant = Participant::create([
            'event_id' => $event->id,
            'participant_code' => 'WINNER01',
            'name' => 'Test Winner',
        ]);
        $evaluation = Evaluation::create(['participant_id' => $participant->id]);
        $prize = Prize::create([
            'event_id' => $event->id,
            'name' => 'Test Prize',
            'type' => Prize::TYPE_ACTUAL,
            'initial_inventory' => 1,
            'current_inventory' => 0,
            'is_active' => true,
        ]);
        GameSession::create([
            'participant_id' => $participant->id,
            'evaluation_id' => $evaluation->id,
            'wheel_spun' => true,
            'spun_at' => now(),
            'prize_id' => $prize->id,
            'claim_status' => 'WON',
        ]);
        PrizeRelease::create([
            'participant_id' => $participant->id,
            'event_id' => $event->id,
            'prize_name' => $prize->name,
            'prize_source' => 'spin_wheel',
            'status' => PrizeRelease::STATUS_NOT_RELEASED,
        ]);

        $this->get("/api/admin/prizes/winners?event_id={$event->id}")
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.participant_code', 'WINNER01')
            ->assertJsonPath('0.participant_name', 'Test Winner')
            ->assertJsonPath('0.prize_name', 'Test Prize')
            ->assertJsonPath('0.claim_status', 'WON');
    }
}
