<?php

namespace Tests\Feature;

use App\Models\Booth;
use App\Models\EvaluationQuestion;
use App\Models\Event;
use App\Models\EventDay;
use App\Models\Participant;
use App\Models\Prize;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AutomaticEventDayTest extends TestCase
{
    use RefreshDatabase;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-10-11 09:00:00', 'Asia/Manila'));
        Sanctum::actingAs(User::factory()->create(['is_admin' => true, 'password' => 'secret-password']));
        $this->event = $this->configuredEvent();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_validation_describes_the_day_launch_will_create_and_its_copy_source(): void
    {
        $previous = $this->day('2026-10-08', EventDay::STATUS_CLOSED, 1);
        $this->prize($previous, 'Tumbler', 10, 3);
        $this->prize($previous, 'Thank You', 50, 20, Prize::TYPE_THANK_YOU);

        $this->postJson('/api/admin/system-launch/validate')->assertOk()
            ->assertJsonPath('new_day.event_date', '2026-10-11')
            ->assertJsonPath('new_day.day_number', 2)
            ->assertJsonPath('new_day.default_choice', 'copy')
            ->assertJsonPath('new_day.copy_source.day_number', 1)
            ->assertJsonPath('new_day.copy_source.prize_count', 2);
    }

    public function test_launch_copies_the_previous_days_prizes_with_quantities_reset(): void
    {
        $previous = $this->day('2026-10-08', EventDay::STATUS_CLOSED, 1);
        $this->prize($previous, 'Tumbler', 10, 3);

        $response = $this->postJson('/api/admin/system-launch', ['password' => 'secret-password', 'new_day_prizes' => 'copy'])
            ->assertOk()
            ->assertJsonPath('opened_event_day.event_date', '2026-10-11')
            ->assertJsonPath('opened_event_day.status', EventDay::STATUS_OPEN)
            ->assertJsonPath('status.status', Event::SYSTEM_LIVE);
        $this->assertStringContainsString('1 prize(s) copied from Day 1', $response->json('detail'));

        $today = EventDay::query()->whereDate('event_date', '2026-10-11')->firstOrFail();
        $this->assertDatabaseHas('prizes', ['event_day_id' => $today->id, 'name' => 'Tumbler', 'initial_inventory' => 10, 'current_inventory' => 10]);
        $this->assertDatabaseHas('prizes', ['event_day_id' => $previous->id, 'name' => 'Tumbler', 'current_inventory' => 3]);
    }

    public function test_launch_can_start_today_empty(): void
    {
        $previous = $this->day('2026-10-08', EventDay::STATUS_CLOSED, 1);
        $this->prize($previous, 'Tumbler', 10, 3);

        $response = $this->postJson('/api/admin/system-launch', ['password' => 'secret-password', 'new_day_prizes' => 'empty'])
            ->assertOk()
            ->assertJsonPath('status.status', Event::SYSTEM_LIVE);
        $this->assertStringContainsString('no prizes yet', $response->json('detail'));

        $today = EventDay::query()->whereDate('event_date', '2026-10-11')->firstOrFail();
        $this->assertSame(0, Prize::query()->where('event_day_id', $today->id)->count());
    }

    public function test_prizes_left_without_a_day_are_adopted_by_the_new_day(): void
    {
        $prize = Prize::create(['event_id' => $this->event->id, 'name' => 'Cap', 'type' => Prize::TYPE_ACTUAL,
            'initial_inventory' => 5, 'current_inventory' => 5, 'is_active' => true]);

        $this->postJson('/api/admin/system-launch', ['password' => 'secret-password'])->assertOk();

        $today = EventDay::query()->whereDate('event_date', '2026-10-11')->firstOrFail();
        $this->assertSame($today->id, $prize->fresh()->event_day_id);
        $this->assertSame(1, Prize::count());
    }

    public function test_copy_without_any_earlier_prizes_is_rejected_before_anything_is_created(): void
    {
        $this->postJson('/api/admin/system-launch', ['password' => 'secret-password', 'new_day_prizes' => 'copy'])
            ->assertStatus(422)
            ->assertJsonFragment(['code' => 'new_day_nothing_to_copy']);

        $this->assertDatabaseCount('event_days', 0);
        $this->assertSame(Event::SYSTEM_NOT_LIVE, $this->event->fresh()->system_status);
    }

    public function test_launch_reuses_todays_existing_day_instead_of_creating_another(): void
    {
        $today = $this->day('2026-10-11', EventDay::STATUS_UPCOMING, 1);
        $this->prize($today, 'Pen', 5, 5);

        $this->postJson('/api/admin/system-launch/validate')->assertOk()->assertJsonPath('new_day', null);
        $this->postJson('/api/admin/system-launch', ['password' => 'secret-password'])->assertOk()
            ->assertJsonPath('opened_event_day.id', $today->id);
        $this->assertDatabaseCount('event_days', 1);
    }

    public function test_a_live_day_left_open_past_midnight_is_stopped_automatically(): void
    {
        $yesterday = $this->day('2026-10-10', EventDay::STATUS_OPEN, 1);
        $this->event->update(['system_status' => Event::SYSTEM_LIVE, 'is_live' => true, 'launched_at' => now()->subDay()]);
        $participant = Participant::create(['event_id' => $this->event->id, 'participant_code' => 'NIGHT1']);

        $this->withHeaders($this->participantSessionHeaders($participant))
            ->getJson('/api/bingo-card?participant_id='.$participant->id)
            ->assertForbidden()->assertJsonPath('error', 'SYSTEM_STOPPED');

        $this->assertSame(Event::SYSTEM_STOPPED, $this->event->fresh()->system_status);
        $this->assertSame(EventDay::STATUS_CLOSED, $yesterday->fresh()->status);
        $this->assertDatabaseHas('participants', ['participant_code' => 'NIGHT1']);
        $this->getJson('/api/admin/system-launch/status')->assertOk()
            ->assertJsonPath('stopped_automatically', true)
            ->assertJsonPath('stopped_event_day.id', $yesterday->id);
    }

    public function test_dashboard_status_poll_also_closes_an_expired_day(): void
    {
        $this->day('2026-10-10', EventDay::STATUS_OPEN, 1);
        $this->event->update(['system_status' => Event::SYSTEM_LIVE, 'is_live' => true, 'launched_at' => now()->subDay()]);

        $this->getJson('/api/admin/system-launch/status')->assertOk()->assertJsonPath('status', Event::SYSTEM_STOPPED);
    }

    public function test_todays_live_day_is_left_alone(): void
    {
        $this->day('2026-10-11', EventDay::STATUS_OPEN, 1);
        $this->event->update(['system_status' => Event::SYSTEM_LIVE, 'is_live' => true, 'launched_at' => now()]);

        $this->getJson('/api/admin/system-launch/status')->assertOk()->assertJsonPath('status', Event::SYSTEM_LIVE);
    }

    private function configuredEvent(): Event
    {
        $event = Event::create([
            'name' => 'RSTW', 'venue' => 'Hall', 'status' => 'active',
            'start_date' => '2026-10-08', 'end_date' => '2026-10-20',
            'total_required_booths' => 1, 'minimum_required_booth_visits' => 1,
            'booth_requirement_mode' => Event::MODE_FIXED_QUOTAS, 'centerpiece_always_included' => true,
            'quota_centerpiece' => 1, 'quota_big_four' => 0, 'quota_confirmed' => 0, 'quota_wildcard' => 0,
        ]);
        Booth::create(['event_id' => $event->id, 'booth_name' => 'Teki', 'zone' => 'Centerpiece',
            'category' => Booth::CATEGORY_CENTERPIECE, 'status' => 'active', 'qr_code' => 'AUTO-DAY-BOOTH']);
        EvaluationQuestion::create(['event_id' => $event->id, 'question' => 'Rate us', 'type' => 'rating',
            'required' => true, 'is_active' => true, 'sort_order' => 1]);

        return $event;
    }

    private function day(string $date, string $status, int $number): EventDay
    {
        return EventDay::create(['event_id' => $this->event->id, 'day_number' => $number, 'event_date' => $date, 'status' => $status]);
    }

    private function prize(EventDay $day, string $name, int $initial, int $current, string $type = Prize::TYPE_ACTUAL): Prize
    {
        return Prize::create(['event_id' => $this->event->id, 'event_day_id' => $day->id, 'name' => $name, 'type' => $type,
            'initial_inventory' => $initial, 'current_inventory' => $current, 'is_active' => true]);
    }
}
