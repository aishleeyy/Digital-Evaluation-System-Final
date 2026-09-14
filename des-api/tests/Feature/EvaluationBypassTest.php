<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Participant;
use App\Models\User;
use App\Services\AdminAuthorizationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EvaluationBypassTest extends TestCase
{
    use RefreshDatabase;

    public function test_authorized_admin_can_bypass_incomplete_bingo_for_evaluation(): void
    {
        $event = Event::create([
            'name' => 'RSTW 2026',
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDay()->toDateString(),
            'status' => 'active',
            'is_live' => true,
            'system_status' => Event::SYSTEM_LIVE,
        ]);

        $participant = Participant::create([
            'event_id' => $event->id,
            'participant_code' => 'BYPASS1',
            'is_plan_b' => false,
        ]);

        $admin = User::create([
            'name' => 'Test Admin',
            'email' => 'bypass-admin@example.test',
            'password' => 'secret-password',
            'is_admin' => true,
        ]);

        Sanctum::actingAs($admin);

        $qrValue = app(AdminAuthorizationService::class)
            ->sharedQrPayload()['qr_value'];

        $ticket = $this->postJson('/api/admin/authorize-action', [
            'action' => AdminAuthorizationService::ACTION_PARTICIPANT_EVALUATION_BYPASS,
            'target_id' => $participant->id,
            'qr_value' => $qrValue,
        ])
            ->assertOk()
            ->json('authorization_token');

        $this->postJson(
            "/api/admin/participants/{$participant->id}/evaluation-bypass",
            [],
            ['X-Admin-Authorization' => $ticket]
        )
            ->assertOk()
            ->assertJsonPath('evaluation_bypass_granted', true);

        $this->assertDatabaseHas('participants', [
            'id' => $participant->id,
            'evaluation_bypass_granted_by' => $admin->id,
        ]);

        $this->withHeaders($this->participantSessionHeaders($participant))
            ->getJson("/api/participants/{$participant->id}/evaluation/status")
            ->assertOk()
            ->assertJsonPath('bingo_complete', false)
            ->assertJsonPath('evaluation_allowed', true)
            ->assertJsonPath('evaluation_bypass_granted', true);

    }

    public function test_bypass_endpoint_rejects_requests_without_a_qr_ticket(): void
    {
        $event = Event::create([
            'name' => 'RSTW 2026',
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDay()->toDateString(),
            'status' => 'active',
        ]);

        $participant = Participant::create([
            'event_id' => $event->id,
            'participant_code' => 'BYPASS2',
        ]);

        $admin = User::create([
            'name' => 'Test Admin',
            'email' => 'no-ticket@example.test',
            'password' => 'secret-password',
            'is_admin' => true,
        ]);

        Sanctum::actingAs($admin);

        $this->postJson(
            "/api/admin/participants/{$participant->id}/evaluation-bypass"
        )->assertForbidden();

        $this->assertNull($participant->fresh()->evaluation_bypass_granted_at);
    }
}
