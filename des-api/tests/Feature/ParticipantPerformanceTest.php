<?php

namespace Tests\Feature;

use App\Models\BingoCard;
use App\Models\BingoCardBooth;
use App\Models\Booth;
use App\Models\Event;
use App\Models\EventDay;
use App\Models\Participant;
use App\Models\ParticipantDevice;
use App\Services\BoothAssignmentService;
use App\Services\BoothProgressService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ParticipantPerformanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_progress_uses_one_aggregate_and_preserves_empty_and_complete_states(): void
    {
        $event = Event::create(['name' => 'Performance Test']);
        $participant = Participant::create(['event_id' => $event->id]);
        $service = app(BoothProgressService::class);
        $this->assertSame(['completed' => 0, 'total' => 0, 'is_complete' => false], $service->progress($participant));
        $card = BingoCard::create(['participant_id' => $participant->id]);
        $booth = Booth::create(['event_id' => $event->id, 'booth_name' => 'Test']);
        BingoCardBooth::create(['bingo_card_id' => $card->id, 'booth_id' => $booth->id, 'status' => 'completed']);
        DB::enableQueryLog(); DB::flushQueryLog();
        $this->assertSame(['completed' => 1, 'total' => 1, 'is_complete' => true], $service->progress($participant));
        $this->assertCount(1, DB::getQueryLog());
        DB::disableQueryLog();
    }

    public function test_repeated_card_reads_do_not_write_device_activity_until_due(): void
    {
        $event = Event::create(['name' => 'Read Test', 'system_status' => 'LIVE', 'is_live' => true]);
        EventDay::create(['event_id' => $event->id, 'day_number' => 1, 'event_date' => now('Asia/Manila')->toDateString(), 'status' => 'OPEN']);
        $participant = Participant::create(['event_id' => $event->id]);
        BingoCard::create(['participant_id' => $participant->id]);
        $device = ParticipantDevice::create(['event_id' => $event->id, 'participant_id' => $participant->id, 'device_identifier_hash' => hash('sha256', 'test-device'), 'first_ip_address' => '127.0.0.1', 'last_ip_address' => '127.0.0.1', 'first_seen_at' => now(), 'last_seen_at' => now()]);
        $this->withHeaders($this->participantSessionHeaders($participant));
        DB::enableQueryLog(); DB::flushQueryLog();
        $this->getJson('/api/bingo-card?participant_id='.$participant->id)->assertOk();
        $writes = array_filter(DB::getQueryLog(), fn ($q) => preg_match('/^\\s*(update|insert|delete)/i', $q['query']));
        $this->assertCount(0, $writes);
        DB::disableQueryLog();
        $this->travel(61)->seconds();
        $this->getJson('/api/bingo-card?participant_id='.$participant->id)->assertOk();
        $this->assertTrue($device->fresh()->last_seen_at->greaterThan($device->last_seen_at));
    }

    public function test_generation_is_idempotent_and_inserts_assignments_in_one_statement(): void
    {
        $event = Event::create(['name' => 'Generation Test', 'booth_requirement_mode' => Event::MODE_FLEXIBLE_SELECTION, 'centerpiece_always_included' => false]);
        $participant = Participant::create(['event_id' => $event->id]);
        for ($i = 0; $i < 10; $i++) {
            $booth = Booth::create(['event_id' => $event->id, 'booth_name' => 'Booth '.$i, 'category' => 'confirmed', 'status' => 'active']);
            $event->requiredBooths()->attach($booth->id);
        }
        DB::enableQueryLog(); DB::flushQueryLog();
        $service = app(BoothAssignmentService::class);
        $first = $service->generateCard($participant);
        $inserts = array_filter(DB::getQueryLog(), fn ($q) => str_starts_with($q['query'], 'insert into "bingo_card_booths"'));
        $this->assertCount(1, $inserts);
        DB::disableQueryLog();
        $second = $service->generateCard($participant);
        $this->assertSame($first->id, $second->id);
        $this->assertSame(10, $second->boothAssignments()->count());
        $this->assertSame(1, BingoCard::count());
    }
}
