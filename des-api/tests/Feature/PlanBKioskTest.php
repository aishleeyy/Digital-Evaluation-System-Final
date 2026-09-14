<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\EventDay;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlanBKioskTest extends TestCase
{
    use RefreshDatabase;

    public function test_kiosk_creates_a_plan_b_participant_that_can_open_live_evaluation(): void
    {
        $event = Event::create([
            'name' => 'Plan B Test Event',
            'start_date' => '2026-08-20',
            'end_date' => '2026-08-30',
            'status' => 'active',
            'is_live' => true,
            'system_status' => Event::SYSTEM_LIVE,
        ]);

        EventDay::create([
            'event_id' => $event->id,
            'day_number' => 1,
            'event_date' => now()->toDateString(),
            'status' => EventDay::STATUS_OPEN,
        ]);

        $registration = $this->postJson('/api/participants/plan-b/register');

        $registration
            ->assertCreated()
            ->assertJsonPath('participation_mode', 'plan_b');

        $participantId = $registration->json('participant_id');
        $sessionToken = $registration->json('session_token');

        $this->assertDatabaseHas('participants', [
            'id' => $participantId,
            'is_plan_b' => true,
        ]);

        $this->withHeader('X-Participant-Session', $sessionToken)
            ->getJson("/api/participants/{$participantId}/evaluation/questions")
            ->assertOk()
            ->assertJsonStructure(['participant', 'affiliation_options', 'questions']);
    }
}
