<?php

namespace Tests\Feature;

use App\Models\BingoCard;
use App\Models\BingoCardBooth;
use App\Models\Booth;
use App\Models\Event;
use App\Models\Participant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ParticipantSessionSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_participant_endpoints_reject_missing_and_mismatched_sessions(): void
    {
        [$first, $second] = $this->participants();

        $this->getJson("/api/bingo-card?participant_id={$first->id}")->assertUnauthorized();

        $this->withHeaders($this->participantSessionHeaders($second))
            ->getJson("/api/bingo-card?participant_id={$first->id}")
            ->assertUnauthorized();

        $this->withHeaders($this->participantSessionHeaders($first))
            ->getJson("/api/bingo-card?participant_id={$first->id}")
            ->assertOk();
    }

    public function test_bingo_response_never_exposes_official_qr_codes(): void
    {
        [$participant] = $this->participants();

        $response = $this->withHeaders($this->participantSessionHeaders($participant))
            ->getJson("/api/bingo-card?participant_id={$participant->id}")
            ->assertOk();

        $this->assertStringNotContainsString('SECRET-BOOTH-QR', $response->getContent());
        $response->assertJsonMissingPath('booths.0.qr_code');
    }

    private function participants(): array
    {
        $event = Event::create([
            'name' => 'Security Test Event',
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDay()->toDateString(),
            'status' => 'active',
            'is_live' => true,
            'system_status' => Event::SYSTEM_LIVE,
        ]);

        $booth = Booth::create([
            'event_id' => $event->id,
            'booth_name' => 'Protected Booth',
            'category' => Booth::CATEGORY_CONFIRMED,
            'status' => 'active',
            'qr_code' => 'SECRET-BOOTH-QR',
        ]);

        $participants = collect(['SEC001', 'SEC002'])->map(function (string $code) use ($event, $booth) {
            $participant = Participant::create([
                'event_id' => $event->id,
                'participant_code' => $code,
            ]);
            $card = BingoCard::create(['participant_id' => $participant->id]);
            BingoCardBooth::create([
                'bingo_card_id' => $card->id,
                'booth_id' => $booth->id,
                'status' => 'assigned',
            ]);

            return $participant;
        });

        return $participants->all();
    }
}
