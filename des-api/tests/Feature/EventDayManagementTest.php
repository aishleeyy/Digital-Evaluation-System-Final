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


    private function makeEvent(): Event
    {
        return Event::create([
            'name' =>
                'Event Day Test',

            'start_date' =>
                '2026-08-20',

            'end_date' =>
                '2026-08-30',

            'status' =>
                'active',
        ]);
    }


    /**
     * Deleted Event Days must never return.
     */
    public function test_deleted_event_days_are_not_recreated(): void
    {
        $event =
            $this->makeEvent();


        $service =
            app(
                EventDayService::class
            );


        $service->addDay(
            $event,
            '2026-08-20'
        );


        $service->addDay(
            $event,
            '2026-08-21'
        );


        foreach (
            $service->listDays(
                $event
            ) as $day
        ) {
            $service->deleteDay(
                $day
            );
        }


        /*
         * Database must actually be empty.
         */
        $this->assertDatabaseCount(
            'event_days',
            0
        );


        /*
         * API/service lookup must stay empty.
         */
        $this->assertCount(
            0,
            $service->listDays(
                $event
            )
        );


        /*
         * Current-day resolution must not
         * regenerate anything.
         */
        $this->assertNull(
            $service->resolveCurrentDay(
                $event
            )
        );


        /*
         * Still empty afterward.
         */
        $this->assertDatabaseCount(
            'event_days',
            0
        );
    }


    /**
     * Dates added in any order must become
     * chronological.
     */
    public function test_added_dates_are_sorted_and_renumbered_chronologically(): void
    {
        $event =
            $this->makeEvent();


        $service =
            app(
                EventDayService::class
            );


        $service->addDay(
            $event,
            '2026-08-25'
        );


        $service->addDay(
            $event,
            '2026-08-22'
        );


        $days =
            $service->addDay(
                $event,
                '2026-08-20'
            );


        $this->assertSame(
            [
                '2026-08-20',
                '2026-08-22',
                '2026-08-25',
            ],

            $days
                ->pluck(
                    'event_date'
                )
                ->map
                ->toDateString()
                ->values()
                ->all()
        );


        $this->assertSame(
            [
                1,
                2,
                3,
            ],

            $days
                ->pluck(
                    'day_number'
                )
                ->map(
                    fn ($number) =>
                        (int) $number
                )
                ->values()
                ->all()
        );
    }


    /**
     * Same date cannot be inserted twice.
     */
    public function test_duplicate_event_date_is_rejected(): void
    {
        $event =
            $this->makeEvent();


        $service =
            app(
                EventDayService::class
            );


        $service->addDay(
            $event,
            '2026-08-20'
        );


        $this->expectException(
            ValidationException::class
        );


        $service->addDay(
            $event,
            '2026-08-20'
        );
    }


    /**
     * Deleting the middle date should rebuild
     * day numbers correctly.
     */
    public function test_deleting_middle_day_renumbers_remaining_days(): void
    {
        $event =
            $this->makeEvent();


        $service =
            app(
                EventDayService::class
            );


        $service->addDay(
            $event,
            '2026-08-20'
        );


        $service->addDay(
            $event,
            '2026-08-21'
        );


        $service->addDay(
            $event,
            '2026-08-22'
        );


        $middle =
            EventDay::where(
                'event_id',
                $event->id
            )
                ->whereDate(
                    'event_date',
                    '2026-08-21'
                )
                ->firstOrFail();


        $days =
            $service->deleteDay(
                $middle
            );


        $this->assertSame(
            [
                '2026-08-20',
                '2026-08-22',
            ],

            $days
                ->pluck(
                    'event_date'
                )
                ->map
                ->toDateString()
                ->values()
                ->all()
        );


        $this->assertSame(
            [
                1,
                2,
            ],

            $days
                ->pluck(
                    'day_number'
                )
                ->map(
                    fn ($number) =>
                        (int) $number
                )
                ->values()
                ->all()
        );
    }
}