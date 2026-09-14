<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Participant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminParticipantPaginationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_participant_table_is_paginated_and_contains_prize_status_fields(): void
    {
        $event = Event::create([
            'name' => 'Pagination Test Event',
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDay()->toDateString(),
            'status' => 'active',
        ]);

        foreach (range(1, 12) as $number) {
            Participant::create([
                'event_id' => $event->id,
                'participant_code' => sprintf('PAGE%02d', $number),
                'is_plan_b' => false,
            ]);
        }

        $admin = User::create([
            'name' => 'Pagination Admin',
            'email' => 'pagination@example.test',
            'password' => 'secret-password',
            'is_admin' => true,
        ]);
        Sanctum::actingAs($admin);

        $this->getJson("/api/admin/participants?event_id={$event->id}&per_page=10&page=1")
            ->assertOk()
            ->assertJsonCount(10, 'data')
            ->assertJsonPath('current_page', 1)
            ->assertJsonPath('last_page', 2)
            ->assertJsonPath('total', 12)
            ->assertJsonStructure([
                'data' => [[
                    'id',
                    'participant_code',
                    'verification_status',
                    'release_status',
                ]],
            ]);
    }
}
