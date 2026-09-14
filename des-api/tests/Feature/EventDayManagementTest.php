<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\EventDay;
use App\Services\EventDayService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class EventDayManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_history_is_sorted_newest_to_oldest(): void
    {
        $event = $this->makeEvent();

        $this->makeDay($event, '2026-08-27', 1);
        $this->makeDay($event, '2026-08-29', 3);
        $this->makeDay($event, '2026-08-28', 2);

        $dates = app(EventDayService::class)
            ->listDays($event)
            ->pluck('event_date')
            ->map->toDateString()
            ->values()
            ->all();

        $this->assertSame([
            '2026-08-29',
            '2026-08-28',
            '2026-08-27',
        ], $dates);
    }

    public function test_service_refuses_to_delete_an_open_day(): void
    {
        $event = $this->makeEvent();
        $open = $this->makeDay(
            $event,
            '2026-08-29',
            1,
            EventDay::STATUS_OPEN
        );

        $this->expectException(ValidationException::class);
        app(EventDayService::class)->deleteDay($open);
    }

    private function makeEvent(): Event
    {
        return Event::create([
            'name' => 'Event Day Test',
            'venue' => 'Test Venue',
            'start_date' => '2026-08-20',
            'end_date' => '2026-08-30',
            'status' => 'active',
        ]);
    }

    private function makeDay(
        Event $event,
        string $date,
        int $number,
        string $status = EventDay::STATUS_ARCHIVED
    ): EventDay {
        return EventDay::create([
            'event_id' => $event->id,
            'day_number' => $number,
            'event_date' => $date,
            'status' => $status,
        ]);
    }
}
