<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\EventDay;
use App\Models\GameSession;
use App\Models\Participant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SpinParticipationModeTest extends TestCase
{
    use RefreshDatabase;

    public function test_spin_status_uses_the_participants_authoritative_mode(): void
    {
        $event = Event::create([
            'name' => 'Mode Test Event',
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDay()->toDateString(),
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

        $digital = Participant::create([
            'event_id' => $event->id,
            'participant_code' => 'DIGITAL1',
            'is_plan_b' => false,
        ]);

        $planB = Participant::create([
            'event_id' => $event->id,
            'participant_code' => 'PLANB001',
            'is_plan_b' => true,
        ]);

        GameSession::create([
            'participant_id' => $digital->id,
            'prize_code' => 'DIGITAL-SPIN-CODE',
        ]);

        GameSession::create([
            'participant_id' => $planB->id,
            'prize_code' => 'PLANB-SPIN-CODE',
        ]);

        $this->withHeaders($this->participantSessionHeaders($digital))
            ->getJson('/api/spin/status?code=DIGITAL-SPIN-CODE')
            ->assertOk()
            ->assertJsonPath('participation_mode', 'digital');

        $this->withHeaders($this->participantSessionHeaders($planB))
            ->getJson('/api/spin/status?code=PLANB-SPIN-CODE')
            ->assertOk()
            ->assertJsonPath('participation_mode', 'plan_b');
    }
}
