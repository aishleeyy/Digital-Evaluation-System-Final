<?php

namespace Tests\Feature;

use App\Models\BingoCard;
use App\Models\BingoCardBooth;
use App\Models\Booth;
use App\Models\Event;
use App\Models\EventDay;
use App\Models\Participant;
use App\Models\Prize;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LiveOperationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_prize_can_be_edited_while_live_and_change_reaches_the_admin_list(): void
    {
        [$event, $day] = $this->liveEvent();
        $prize = $this->prize($event, $day, 10, 10);

        $this->putJson('/api/admin/prizes/'.$prize->id, $this->prizePayload($event, $day, [
            'name' => 'Renamed Tumbler', 'initial_inventory' => 15, 'current_inventory' => 15,
            'expected_current_inventory' => 10,
        ]))->assertOk()->assertJsonPath('name', 'Renamed Tumbler');

        $this->getJson("/api/admin/prizes?event_id={$event->id}&event_day_id={$day->id}")->assertOk()
            ->assertJsonPath('0.name', 'Renamed Tumbler')
            ->assertJsonPath('0.current_inventory', 15);
    }

    public function test_renaming_a_prize_keeps_units_won_while_the_form_was_open(): void
    {
        [$event, $day] = $this->liveEvent();
        $prize = $this->prize($event, $day, 10, 10);
        $prize->decrement('current_inventory', 2);

        $this->putJson('/api/admin/prizes/'.$prize->id, $this->prizePayload($event, $day, [
            'name' => 'New name', 'current_inventory' => 10, 'expected_current_inventory' => 10,
        ]))->assertOk();

        $this->assertSame(8, $prize->fresh()->current_inventory);
        $this->assertSame('New name', $prize->fresh()->name);
    }

    public function test_changing_stock_from_a_stale_form_is_rejected_instead_of_overwriting_wins(): void
    {
        [$event, $day] = $this->liveEvent();
        $prize = $this->prize($event, $day, 10, 10);
        $prize->decrement('current_inventory', 2);

        $this->putJson('/api/admin/prizes/'.$prize->id, $this->prizePayload($event, $day, [
            'current_inventory' => 5, 'expected_current_inventory' => 10,
        ]))->assertStatus(409)
            ->assertJsonPath('error', 'PRIZE_INVENTORY_CHANGED')
            ->assertJsonPath('prize.current_inventory', 8);

        $this->assertSame(8, $prize->fresh()->current_inventory);
    }

    public function test_prizes_can_be_added_while_live_but_not_removed(): void
    {
        [$event, $day] = $this->liveEvent();
        $prize = $this->prize($event, $day, 10, 10);

        $this->postJson('/api/admin/prizes', $this->prizePayload($event, $day, ['name' => 'Power bank']))->assertCreated();
        $this->getJson("/api/admin/prizes?event_id={$event->id}&event_day_id={$day->id}")->assertOk()->assertJsonCount(2);
        $this->deleteJson('/api/admin/prizes/'.$prize->id)->assertStatus(409)->assertJsonPath('error', 'EVENT_SETUP_LOCKED');
    }

    public function test_a_future_event_day_can_be_added_while_live(): void
    {
        [$event] = $this->liveEvent();
        $service = app(\App\Services\AdminAuthorizationService::class);
        $ticket = $service->validateSharedQr(
            auth()->user(), $service->sharedQrPayload()['qr_value'], \App\Services\AdminAuthorizationService::ACTION_EVENT_DAY_CREATE
        );

        $this->withHeader('X-Admin-Authorization', $ticket['authorization_token'])
            ->postJson('/api/admin/event-days', ['event_id' => $event->id, 'event_date' => now('Asia/Manila')->addDays(2)->toDateString()])
            ->assertCreated()->assertJsonPath('event_day.day_number', 2);
        $this->assertSame(Event::SYSTEM_LIVE, $event->fresh()->system_status);
    }

    public function test_inactivating_a_booth_stamps_it_on_every_unfinished_card(): void
    {
        [$event, $day] = $this->liveEvent();
        $booth = Booth::create(['event_id' => $event->id, 'booth_name' => 'Robotics', 'category' => Booth::CATEGORY_CONFIRMED,
            'status' => 'active', 'qr_code' => 'ROBOTICS-QR']);
        $other = Booth::create(['event_id' => $event->id, 'booth_name' => 'Energy', 'category' => Booth::CATEGORY_CONFIRMED,
            'status' => 'active', 'qr_code' => 'ENERGY-QR']);
        $participant = Participant::create(['event_id' => $event->id, 'participant_code' => 'LIVE01']);
        $card = BingoCard::create(['participant_id' => $participant->id]);
        BingoCardBooth::create(['bingo_card_id' => $card->id, 'booth_id' => $booth->id, 'status' => 'assigned']);
        BingoCardBooth::create(['bingo_card_id' => $card->id, 'booth_id' => $other->id, 'status' => 'assigned']);
        $scanned = BingoCard::create(['participant_id' => Participant::create(['event_id' => $event->id, 'participant_code' => 'LIVE02'])->id]);
        $realScan = BingoCardBooth::create(['bingo_card_id' => $scanned->id, 'booth_id' => $booth->id, 'status' => 'completed', 'completed_at' => now()->subHour()]);
        $headers = $this->participantSessionHeaders($participant);

        $this->patchJson('/api/admin/booths/'.$booth->id.'/status', ['status' => 'inactive'])->assertOk()
            ->assertJsonPath('booth.status', 'inactive')
            ->assertJsonPath('stamped', 1);

        $this->withHeaders($headers)->getJson('/api/bingo-card?participant_id='.$participant->id)->assertOk()
            ->assertJsonPath('booths.0.status', 'completed')
            ->assertJsonPath('booths.0.completion_source', 'booth_inactive')
            ->assertJsonPath('booths.1.status', 'assigned');
        $this->assertDatabaseHas('bingo_card_booths', ['bingo_card_id' => $card->id, 'booth_id' => $booth->id, 'event_day_id' => $day->id]);
        $this->assertNull($realScan->fresh()->completion_source);

        // Auto-stamps complete cards but are not booth visits.
        $this->getJson('/api/admin/dashboard?event_id='.$event->id)->assertOk()->assertJsonCount(1, 'recent_booth_scans');

        // Reactivating keeps stamps already granted; the booth is scannable again for new cards.
        $this->patchJson('/api/admin/booths/'.$booth->id.'/status', ['status' => 'active'])->assertOk();
        $this->assertDatabaseHas('bingo_card_booths', ['bingo_card_id' => $card->id, 'booth_id' => $booth->id, 'status' => 'completed']);
    }

    public function test_a_scan_racing_an_inactivation_is_stamped_instead_of_rejected(): void
    {
        [$event] = $this->liveEvent();
        $booth = Booth::create(['event_id' => $event->id, 'booth_name' => 'Robotics', 'category' => Booth::CATEGORY_CONFIRMED,
            'status' => 'inactive', 'qr_code' => 'ROBOTICS-QR']);
        $participant = Participant::create(['event_id' => $event->id, 'participant_code' => 'RACE01']);
        $card = BingoCard::create(['participant_id' => $participant->id]);
        BingoCardBooth::create(['bingo_card_id' => $card->id, 'booth_id' => $booth->id, 'status' => 'assigned']);

        $this->withHeaders($this->participantSessionHeaders($participant))->postJson('/api/scan/complete', [
            'participant_id' => $participant->id, 'expected_booth_id' => $booth->id, 'scanned_qr' => 'ANYTHING',
        ])->assertOk()->assertJsonPath('result', 'inactive');

        $this->assertDatabaseHas('bingo_card_booths', ['bingo_card_id' => $card->id, 'status' => 'completed', 'completion_source' => 'booth_inactive']);
    }

    public function test_booth_status_rejects_unknown_values_and_full_edit_no_longer_changes_status(): void
    {
        [$event] = $this->liveEvent();
        $event->update(['system_status' => Event::SYSTEM_STOPPED, 'is_live' => false]);
        $booth = Booth::create(['event_id' => $event->id, 'booth_name' => 'Energy', 'zone' => 'Zone 1', 'category' => 'confirmed', 'status' => 'active']);

        $this->patchJson('/api/admin/booths/'.$booth->id.'/status', ['status' => 'closed'])->assertUnprocessable();
        $this->putJson('/api/admin/booths/'.$booth->id, ['booth_name' => 'Energy Hall', 'zone' => 'Zone 1', 'category' => 'confirmed',
            'event_id' => $event->id, 'status' => 'inactive'])->assertOk();
        $this->assertSame('active', $booth->fresh()->status);
    }

    public function test_participant_routes_report_a_stopped_system_with_a_distinct_error(): void
    {
        [$event] = $this->liveEvent();
        $participant = Participant::create(['event_id' => $event->id, 'participant_code' => 'STOP01']);
        $event->update(['system_status' => Event::SYSTEM_STOPPED, 'is_live' => false]);

        $this->withHeaders($this->participantSessionHeaders($participant))
            ->getJson('/api/bingo-card?participant_id='.$participant->id)
            ->assertForbidden()->assertJsonPath('error', 'SYSTEM_STOPPED');
        $this->getJson('/api/event/availability')->assertOk()
            ->assertJsonPath('reason', 'system_stopped')
            ->assertJsonPath('system_status', Event::SYSTEM_STOPPED);
    }

    private function liveEvent(): array
    {
        Sanctum::actingAs(User::factory()->create(['is_admin' => true]));
        $event = Event::create([
            'name' => 'Live Ops Event', 'status' => 'active', 'is_live' => true, 'system_status' => Event::SYSTEM_LIVE,
            'start_date' => now('Asia/Manila')->toDateString(), 'end_date' => now('Asia/Manila')->addDay()->toDateString(),
        ]);
        $day = EventDay::create(['event_id' => $event->id, 'day_number' => 1,
            'event_date' => now('Asia/Manila')->toDateString(), 'status' => EventDay::STATUS_OPEN]);

        return [$event, $day];
    }

    private function prize(Event $event, EventDay $day, int $initial, int $current): Prize
    {
        return Prize::create(['event_id' => $event->id, 'event_day_id' => $day->id, 'name' => 'Tumbler',
            'type' => Prize::TYPE_ACTUAL, 'initial_inventory' => $initial, 'current_inventory' => $current, 'is_active' => true]);
    }

    private function prizePayload(Event $event, EventDay $day, array $overrides = []): array
    {
        return array_replace([
            'event_id' => $event->id, 'event_day_id' => $day->id, 'name' => 'Tumbler', 'type' => Prize::TYPE_ACTUAL,
            'initial_inventory' => 10, 'current_inventory' => 10, 'is_active' => true,
        ], $overrides);
    }
}
