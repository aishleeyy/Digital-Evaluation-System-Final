<?php

namespace Tests\Feature;

use App\Models\Event;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlanBKioskTest extends TestCase
{
    use RefreshDatabase;

    public function test_kiosk_creates_a_plan_b_participant_that_can_open_live_evaluation(): void
    {
        Event::create([
            'name' => 'Plan B Test Event',
            'start_date' => '2026-08-20',
            'end_date' => '2026-08-30',
            'status' => 'active',
        ]);

        $registration = $this->postJson('/api/participants/plan-b/register');

        $registration
            ->assertCreated()
            ->assertJsonPath('participation_mode', 'plan_b');

        $participantId = $registration->json('participant_id');

        $this->assertDatabaseHas('participants', [
            'id' => $participantId,
            'is_plan_b' => true,
        ]);

        $this->getJson("/api/participants/{$participantId}/evaluation/questions")
            ->assertOk()
            ->assertJsonStructure(['participant', 'affiliation_options', 'questions']);
    }
}
