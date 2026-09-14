<?php

namespace Tests\Feature;

use App\Models\BingoCard;
use App\Models\BingoCardBooth;
use App\Models\Booth;
use App\Models\Event;
use App\Models\EventDay;
use App\Models\Participant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WildcardScanRuleTest extends TestCase
{
    use RefreshDatabase;

    public function test_wildcard_rejects_a_booth_assigned_to_the_participants_card(): void
    {
        [
            'participant' => $participant,
            'card' => $card,
            'assignedBooth' => $assignedBooth,
            'wildcardAssignment' => $wildcardAssignment,
        ] = $this->createBingoScenario();

        $response = $this->withHeaders($this->participantSessionHeaders($participant))->postJson(
            '/api/scan/complete',
            [
                'participant_id' => $participant->id,
                'expected_booth_id' => $wildcardAssignment->booth_id,
                'scanned_qr' => $assignedBooth->qr_code,
            ]
        );

        $response
            ->assertOk()
            ->assertJson([
                'result' => 'assigned_booth',
                'scanned_booth_name' => $assignedBooth->booth_name,
            ])
            ->assertJsonFragment([
                'message' =>
                    "{$assignedBooth->booth_name} is already one of the booths on your Bingo card. Please scan a different booth for this Wild Card.",
            ]);

        $this->assertDatabaseHas(
            'bingo_card_booths',
            [
                'id' => $wildcardAssignment->id,
                'bingo_card_id' => $card->id,
                'status' => 'assigned',
                'scanned_booth_id' => null,
            ]
        );
    }

    public function test_wildcard_accepts_an_active_same_event_booth_not_on_the_card(): void
    {
        [
            'participant' => $participant,
            'card' => $card,
            'event' => $event,
            'wildcardAssignment' => $wildcardAssignment,
        ] = $this->createBingoScenario();

        $eligibleBooth = Booth::create([
            'event_id' => $event->id,
            'booth_name' => 'Eligible Extra Booth',
            'category' => Booth::CATEGORY_CONFIRMED,
            'status' => 'active',
            'qr_code' => 'TEST-ELIGIBLE-EXTRA-BOOTH',
        ]);

        $response = $this->withHeaders($this->participantSessionHeaders($participant))->postJson(
            '/api/scan/complete',
            [
                'participant_id' => $participant->id,
                'expected_booth_id' => $wildcardAssignment->booth_id,
                'scanned_qr' => $eligibleBooth->qr_code,
            ]
        );

        $response
            ->assertOk()
            ->assertJson([
                'result' => 'success',
                'booth_id' => $eligibleBooth->id,
                'wildcard' => true,
            ]);

        $this->assertDatabaseHas(
            'bingo_card_booths',
            [
                'id' => $wildcardAssignment->id,
                'bingo_card_id' => $card->id,
                'status' => 'completed',
                'scanned_booth_id' => $eligibleBooth->id,
            ]
        );
    }

    private function createBingoScenario(): array
    {
        $event = Event::create([
            'name' => 'Wildcard Rule Test Event',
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

        $participant = Participant::create([
            'event_id' => $event->id,
            'participant_code' => 'WILD01',
        ]);

        $card = BingoCard::create([
            'participant_id' => $participant->id,
        ]);

        $assignedBooth = Booth::create([
            'event_id' => $event->id,
            'booth_name' => 'Assigned Digital Booth',
            'category' => Booth::CATEGORY_CONFIRMED,
            'status' => 'active',
            'qr_code' => 'TEST-ASSIGNED-DIGITAL-BOOTH',
        ]);

        $wildcardBooth = Booth::create([
            'event_id' => $event->id,
            'booth_name' => 'Wildcard Slot',
            'category' => Booth::CATEGORY_WILDCARD,
            'status' => 'active',
            'qr_code' => 'TEST-WILDCARD-SLOT',
        ]);

        BingoCardBooth::create([
            'bingo_card_id' => $card->id,
            'booth_id' => $assignedBooth->id,
            'status' => 'assigned',
        ]);

        $wildcardAssignment = BingoCardBooth::create([
            'bingo_card_id' => $card->id,
            'booth_id' => $wildcardBooth->id,
            'status' => 'assigned',
        ]);

        return compact(
            'event',
            'participant',
            'card',
            'assignedBooth',
            'wildcardAssignment'
        );
    }
}
