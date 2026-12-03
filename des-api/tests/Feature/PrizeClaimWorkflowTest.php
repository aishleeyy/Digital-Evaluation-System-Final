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

class PrizeClaimWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['is_admin' => true]);
        Sanctum::actingAs($this->admin);

        $this->event = Event::create([
            'name' => 'Prize Verification Event',
            'venue' => 'Main Hall',
            'start_date' => '2026-10-23',
            'end_date' => '2026-10-25',
            'status' => 'active',
        ]);
    }

    public function test_verify_qr_with_prize_code_and_participant_code(): void
    {
        $participant = Participant::create([
            'event_id' => $this->event->id,
            'participant_code' => '68UU3F',
            'name' => 'John Doe',
        ]);
        $evaluation = Evaluation::create(['participant_id' => $participant->id]);
        $prize = Prize::create([
            'event_id' => $this->event->id,
            'name' => '500 Cash Prize',
            'type' => Prize::TYPE_ACTUAL,
            'initial_inventory' => 10,
            'current_inventory' => 9,
            'is_active' => true,
        ]);
        $session = GameSession::create([
            'participant_id' => $participant->id,
            'evaluation_id' => $evaluation->id,
            'wheel_spun' => true,
            'spun_at' => now(),
            'prize_id' => $prize->id,
            'prize_code' => 'PZ-CLAIM-123456',
            'claim_status' => 'UNCLAIMED',
        ]);

        // 1. Verify via RSTW-PRIZE: prefix
        $response1 = $this->postJson('/api/admin/prize-claims/verify', [
            'qr_value' => 'RSTW-PRIZE:PZ-CLAIM-123456',
        ]);
        $response1->assertOk()
            ->assertJsonPath('verified', true)
            ->assertJsonPath('already_released', false)
            ->assertJsonPath('participant_code', '68UU3F')
            ->assertJsonPath('prize_name', '500 Cash Prize')
            ->assertJsonPath('verification_status', 'CLAIMED');

        $session->refresh();
        $this->assertEquals('CLAIMED', $session->claim_status);

        // 2. Verify via RSTW-PARTICIPANT: prefix
        $response2 = $this->postJson('/api/admin/prize-claims/verify', [
            'qr_value' => 'RSTW-PARTICIPANT:68UU3F',
        ]);
        $response2->assertOk()
            ->assertJsonPath('verified', true)
            ->assertJsonPath('participant_code', '68UU3F')
            ->assertJsonPath('prize_name', '500 Cash Prize');

        // 3. Verify via raw participant code
        $response3 = $this->postJson('/api/admin/prize-claims/verify', [
            'qr_value' => '68UU3F',
        ]);
        $response3->assertOk()
            ->assertJsonPath('verified', true)
            ->assertJsonPath('participant_code', '68UU3F');

        // 4. Confirm prize release
        $releaseResponse = $this->postJson("/api/admin/participants/{$participant->id}/confirm-prize-release");
        $releaseResponse->assertOk()
            ->assertJsonPath('released', true)
            ->assertJsonPath('release_status', 'RELEASED')
            ->assertJsonPath('participant_code', '68UU3F');

        $this->assertDatabaseHas('prize_releases', [
            'participant_id' => $participant->id,
            'status' => 'RELEASED',
            'released_by_admin_id' => $this->admin->id,
        ]);

        // 5. Subsequent verify returns already_released = true
        $subsequentVerify = $this->postJson('/api/admin/prize-claims/verify', [
            'qr_value' => 'RSTW-PARTICIPANT:68UU3F',
        ]);
        $subsequentVerify->assertOk()
            ->assertJsonPath('already_released', true)
            ->assertJsonPath('release_status', 'RELEASED');
    }

    public function test_rejects_unspun_wheel_and_no_prize(): void
    {
        $unspunParticipant = Participant::create([
            'event_id' => $this->event->id,
            'participant_code' => 'NOTSPUN1',
        ]);
        Evaluation::create(['participant_id' => $unspunParticipant->id]);
        GameSession::create([
            'participant_id' => $unspunParticipant->id,
            'wheel_spun' => false,
        ]);

        $res1 = $this->postJson('/api/admin/prize-claims/verify', [
            'qr_value' => 'NOTSPUN1',
        ]);
        $res1->assertStatus(409)
            ->assertJsonPath('wheel_spun', false);

        $noPrizeParticipant = Participant::create([
            'event_id' => $this->event->id,
            'participant_code' => 'NOPRIZE1',
        ]);
        Evaluation::create(['participant_id' => $noPrizeParticipant->id]);
        $thankYouPrize = Prize::create([
            'event_id' => $this->event->id,
            'name' => 'Thank You',
            'type' => Prize::TYPE_THANK_YOU,
            'initial_inventory' => 100,
            'current_inventory' => 100,
            'is_active' => true,
        ]);
        GameSession::create([
            'participant_id' => $noPrizeParticipant->id,
            'wheel_spun' => true,
            'prize_id' => $thankYouPrize->id,
        ]);

        $res2 = $this->postJson('/api/admin/prize-claims/verify', [
            'qr_value' => 'NOPRIZE1',
        ]);
        $res2->assertStatus(409)
            ->assertJsonPath('prize_name', 'No Prize');
    }
}

