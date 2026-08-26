<?php

namespace Tests\Feature;

use App\Models\BingoCard;
use App\Models\BingoCardBooth;
use App\Models\Booth;
use App\Models\Event;
use App\Models\Participant;
use App\Services\BoothAssignmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BoothAssignmentServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_assignment_uses_fair_random_selection_regardless_of_prior_visits(): void
    {
        $event = Event::create([
            'name' => 'Test Event',
            'start_date' => now(),
            'end_date' => now(),
            'minimum_required_booth_visits' => 1,

            // Explicitly configure this test so exactly one
            // confirmed booth is assigned per participant.
            'booth_requirement_mode' => Event::MODE_FIXED_QUOTAS,
            'centerpiece_always_included' => false,
            'quota_centerpiece' => 0,
            'quota_big_four' => 0,
            'quota_confirmed' => 1,
            'quota_wildcard' => 0,
            'total_required_booths' => 1,
        ]);

        $popularBooth = Booth::create([
            'event_id' => $event->id,
            'booth_name' => 'Popular Booth',
            'category' => Booth::CATEGORY_CONFIRMED,
            'status' => 'active',
        ]);

        $quietBooth = Booth::create([
            'event_id' => $event->id,
            'booth_name' => 'Quiet Booth',
            'category' => Booth::CATEGORY_CONFIRMED,
            'status' => 'active',
        ]);

        // Give the popular booth many historical assignments.
        // The new fair-shuffle algorithm must NOT use these counts
        // to bias future participants.
        for ($i = 0; $i < 20; $i++) {
            $dummyParticipant = Participant::create([
                'event_id' => $event->id,
            ]);

            $dummyCard = BingoCard::create([
                'participant_id' => $dummyParticipant->id,
            ]);

            BingoCardBooth::create([
                'bingo_card_id' => $dummyCard->id,
                'booth_id' => $popularBooth->id,
                'status' => 'assigned',
            ]);
        }

        $service = new BoothAssignmentService();

        $quietPicks = 0;
        $popularPicks = 0;
        $trials = 200;

        for ($i = 0; $i < $trials; $i++) {
            $participant = Participant::create([
                'event_id' => $event->id,
            ]);

            $card = $service->assignForParticipant($participant);

            $pickedBoothId = (int) $card
                ->boothAssignments()
                ->value('booth_id');

            if ($pickedBoothId === (int) $quietBooth->id) {
                $quietPicks++;
            }

            if ($pickedBoothId === (int) $popularBooth->id) {
                $popularPicks++;
            }
        }

        // Every trial must assign exactly one of the two eligible booths.
        $this->assertSame(
            $trials,
            $quietPicks + $popularPicks
        );

        // Both booths must continue receiving assignments.
        $this->assertGreaterThan(0, $quietPicks);
        $this->assertGreaterThan(0, $popularPicks);

        // Fair random selection should remain reasonably balanced.
        // A wide 30%-70% tolerance avoids normal random fluctuation
        // while catching the old weighted-by-history behavior.
        $this->assertGreaterThanOrEqual(60, $quietPicks);
        $this->assertLessThanOrEqual(140, $quietPicks);

        $this->assertGreaterThanOrEqual(60, $popularPicks);
        $this->assertLessThanOrEqual(140, $popularPicks);
    }
}