<?php

namespace App\Services;

use App\Models\Event;
use App\Models\EventDay;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EventDayService
{
    /**
     * Return all Event Days exactly as they currently
     * exist in the database.
     *
     * Empty event-day lists are completely valid.
     */
    public function listDays(Event $event): Collection
    {
        return EventDay::query()
            ->where('event_id', $event->id)
            ->orderBy('event_date', 'asc')
            ->orderBy('id', 'asc')
            ->get();
    }

    /**
     * Add a manually selected Event Day.
     *
     * Rules:
     *
     * - Duplicate dates are not allowed.
     * - Dates are always sorted chronologically.
     * - Earliest date becomes Day 1.
     * - Second earliest becomes Day 2.
     * - Third earliest becomes Day 3.
     * - etc.
     */
    public function addDay(
        Event $event,
        string $eventDate
    ): Collection {
        /*
         * Normalize the submitted date.
         */
        $date = Carbon::parse(
            $eventDate
        )->toDateString();

        return DB::transaction(
            function () use (
                $event,
                $date
            ) {
                /*
                 * Prevent exact duplicate dates.
                 */
                $duplicateExists =
                    EventDay::query()
                        ->where(
                            'event_id',
                            $event->id
                        )
                        ->whereDate(
                            'event_date',
                            $date
                        )
                        ->exists();

                if ($duplicateExists) {
                    throw ValidationException::withMessages([
                        'event_date' => [
                            'This date has already been added to the event.',
                        ],
                    ]);
                }

                /*
                 * Give the newly-created record a temporary
                 * unique day number.
                 *
                 * We are NOT deciding its final Day Number here.
                 *
                 * The final Day Number will be determined purely
                 * by chronological date order.
                 */
                $maximumDayNumber =
                    (int) EventDay::query()
                        ->where(
                            'event_id',
                            $event->id
                        )
                        ->max(
                            'day_number'
                        );

                $temporaryDayNumber =
                    $maximumDayNumber + 1;

                if ($temporaryDayNumber < 1) {
                    $temporaryDayNumber = 1;
                }

                EventDay::create([
                    'event_id' =>
                        $event->id,

                    'day_number' =>
                        $temporaryDayNumber,

                    'event_date' =>
                        $date,

                    'status' =>
                        EventDay::STATUS_UPCOMING,
                ]);

                /*
                 * Rearrange every day chronologically.
                 *
                 * Example:
                 *
                 * Existing:
                 * Aug 19 = Day 1
                 *
                 * Add:
                 * Aug 18
                 *
                 * Result:
                 * Aug 18 = Day 1
                 * Aug 19 = Day 2
                 */
                $this->renumberDays(
                    $event
                );

                return $this->listDays(
                    $event
                );
            }
        );
    }

    /**
     * Permanently delete an Event Day.
     *
     * The deleted date is NOT regenerated.
     */
    public function deleteDay(
        EventDay $day
    ): Collection {
        return DB::transaction(
            function () use (
                $day
            ) {
                /*
                 * Get the event before deleting
                 * the EventDay record.
                 */
                $event =
                    Event::findOrFail(
                        $day->event_id
                    );

                /*
                 * Permanently delete the row.
                 */
                $day->delete();

                /*
                 * Rebuild Day Numbers for whatever
                 * Event Days remain.
                 *
                 * If no Event Days remain, this method
                 * simply does nothing.
                 */
                $this->renumberDays(
                    $event
                );

                return $this->listDays(
                    $event
                );
            }
        );
    }

    /**
     * Rebuild Day Numbers using chronological date order.
     *
     * IMPORTANT:
     *
     * This uses a TWO-PHASE update.
     *
     * Why?
     *
     * The database may have:
     *
     * UNIQUE(event_id, day_number)
     *
     * Example:
     *
     * Current:
     * Aug 19 = Day 1
     * Aug 18 = Day 2
     *
     * Desired:
     * Aug 18 = Day 1
     * Aug 19 = Day 2
     *
     * If we simply update Aug 19 from 1 -> 2,
     * SQLite rejects it because Aug 18 is still
     * temporarily Day 2.
     *
     * Therefore:
     *
     * PHASE 1:
     *
     * Aug 18 = 1001
     * Aug 19 = 1002
     *
     * PHASE 2:
     *
     * Aug 18 = 1
     * Aug 19 = 2
     *
     * This avoids all temporary UNIQUE constraint
     * conflicts.
     */
    public function renumberDays(
        Event $event
    ): void {
        /*
         * Get all days in TRUE chronological order.
         */
        $days =
            EventDay::query()
                ->where(
                    'event_id',
                    $event->id
                )
                ->orderBy(
                    'event_date',
                    'asc'
                )
                ->orderBy(
                    'id',
                    'asc'
                )
                ->get();

        /*
         * Nothing to renumber.
         */
        if ($days->isEmpty()) {
            return;
        }

        /*
         * Find the largest existing Day Number.
         */
        $currentMaximum =
            (int) EventDay::query()
                ->where(
                    'event_id',
                    $event->id
                )
                ->max(
                    'day_number'
                );

        /*
         * Start temporary numbering far above
         * all currently-used Day Numbers.
         */
        $temporaryStart =
            max(
                $currentMaximum + 1000,
                1000
            );

        /*
         * =====================================================
         * PHASE 1
         * =====================================================
         *
         * Move every row to temporary unique Day Numbers.
         *
         * We use direct query updates so the in-memory model
         * state cannot interfere with the operation.
         */
        foreach (
            $days as $index => $day
        ) {
            EventDay::query()
                ->where(
                    'id',
                    $day->id
                )
                ->update([
                    'day_number' =>
                        $temporaryStart
                        + $index
                        + 1,
                ]);
        }

        /*
         * =====================================================
         * PHASE 2
         * =====================================================
         *
         * Assign final Day Numbers according to the
         * actual chronological order.
         *
         * Earliest date = Day 1.
         */
        foreach (
            $days as $index => $day
        ) {
            EventDay::query()
                ->where(
                    'id',
                    $day->id
                )
                ->update([
                    'day_number' =>
                        $index + 1,
                ]);
        }
    }

    /**
     * Find the currently OPEN Event Day.
     *
     * Only existing rows are considered.
     */
    public function currentOpenDay(
        Event $event
    ): ?EventDay {
        return EventDay::query()
            ->where(
                'event_id',
                $event->id
            )
            ->where(
                'status',
                EventDay::STATUS_OPEN
            )
            ->orderBy(
                'event_date',
                'asc'
            )
            ->first();
    }

    /**
     * Resolve the current Event Day.
     *
     * IMPORTANT:
     *
     * This method NEVER automatically creates
     * missing Event Days.
     *
     * If an admin deleted all Event Days,
     * this returns null.
     */
    public function resolveCurrentDay(
        Event $event
    ): ?EventDay {
        /*
         * Use explicitly OPEN day first.
         */
        $openDay =
            $this->currentOpenDay(
                $event
            );

        if ($openDay) {
            return $openDay;
        }

        /*
         * Check if TODAY exists among the
         * manually-configured Event Days.
         */
        $today =
            Carbon::today()
                ->toDateString();

        $todayRow =
            EventDay::query()
                ->where(
                    'event_id',
                    $event->id
                )
                ->whereDate(
                    'event_date',
                    $today
                )
                ->first();

        /*
         * If today's configured day is upcoming,
         * it may automatically become OPEN.
         *
         * This only changes an existing row.
         *
         * It does NOT create a new Event Day.
         */
        if (
            $todayRow
            &&
            $todayRow->status
                === EventDay::STATUS_UPCOMING
        ) {
            return $this->openDay(
                $todayRow
            );
        }

        if ($todayRow) {
            return $todayRow;
        }

        /*
         * No matching current configured day.
         *
         * Return null rather than generating
         * dates from the Event start/end dates.
         */
        return null;
    }

    /**
     * Open an existing Event Day.
     */
    public function openDay(
        EventDay $day
    ): EventDay {
        $day->update([
            'status' =>
                EventDay::STATUS_OPEN,

            'opened_at' =>
                $day->opened_at
                ?? now(),
        ]);

        return $day->fresh();
    }

    /**
     * Close an existing Event Day.
     */
    public function closeDay(
        EventDay $day
    ): EventDay {
        $day->update([
            'status' =>
                EventDay::STATUS_CLOSED,

            'closed_at' =>
                now(),
        ]);

        return $day->fresh();
    }

    /**
     * Archive an existing Event Day.
     */
    public function archiveDay(
        EventDay $day
    ): EventDay {
        $day->update([
            'status' =>
                EventDay::STATUS_ARCHIVED,

            'archived_at' =>
                now(),
        ]);

        return $day->fresh();
    }
}