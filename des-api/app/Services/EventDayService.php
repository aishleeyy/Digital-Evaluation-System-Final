<?php

namespace App\Services;

use App\Models\Event;
use App\Models\EventDay;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EventDayService
{
    public function listDays(Event $event): Collection
    {
        return EventDay::query()
            ->where('event_id', $event->id)
            ->orderByDesc('event_date')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Create or reopen the authoritative Philippine calendar date.
     * The browser never supplies this date.
     */
    public function activateToday(Event $event): array
    {
        $today = Carbon::now('Asia/Manila')->toDateString();

        return DB::transaction(function () use ($event, $today) {
            $day = EventDay::query()
                ->where('event_id', $event->id)
                ->whereDate('event_date', $today)
                ->lockForUpdate()
                ->first();

            $created = false;

            if (!$day) {
                $nextNumber = max(
                    1,
                    (int) EventDay::query()
                        ->where('event_id', $event->id)
                        ->max('day_number') + 1
                );

                try {
                    $day = EventDay::create([
                        'event_id' => $event->id,
                        'day_number' => $nextNumber,
                        'event_date' => $today,
                        'status' => EventDay::STATUS_UPCOMING,
                    ]);
                    $created = true;
                } catch (QueryException $exception) {
                    // A concurrent launch may have won the unique
                    // (event_id, event_date) insert. Reuse that row.
                    $day = EventDay::query()
                        ->where('event_id', $event->id)
                        ->whereDate('event_date', $today)
                        ->lockForUpdate()
                        ->first();

                    if (!$day) {
                        throw $exception;
                    }
                }
            }

            $otherOpenDay = EventDay::query()
                ->where('event_id', $event->id)
                ->where('status', EventDay::STATUS_OPEN)
                ->where('id', '!=', $day->id)
                ->lockForUpdate()
                ->first();

            if ($otherOpenDay) {
                throw ValidationException::withMessages([
                    'event_day' => [
                        "Day {$otherOpenDay->day_number} is already OPEN. Stop it before launching another Event Day.",
                    ],
                ]);
            }

            $reopened = $day->status !== EventDay::STATUS_OPEN;

            if ($reopened) {
                $day->update([
                    'status' => EventDay::STATUS_OPEN,
                    'opened_at' => Carbon::now('Asia/Manila'),
                    'closed_at' => null,
                    'archived_at' => null,
                ]);
            }

            $this->renumberDays($event);

            return [
                'day' => $day->fresh(),
                'created' => $created,
                'reopened' => !$created && $reopened,
                'date' => $today,
            ];
        });
    }

    public function reopenArchivedDay(EventDay $day): EventDay
    {
        return DB::transaction(function () use ($day) {
            $lockedDay = EventDay::query()
                ->lockForUpdate()
                ->findOrFail($day->id);

            if ($lockedDay->status !== EventDay::STATUS_ARCHIVED) {
                throw ValidationException::withMessages([
                    'event_day' => [
                        'Only an archived Event Day can be reopened.',
                    ],
                ]);
            }

            $otherOpenDay = EventDay::query()
                ->where('event_id', $lockedDay->event_id)
                ->where('status', EventDay::STATUS_OPEN)
                ->where('id', '!=', $lockedDay->id)
                ->lockForUpdate()
                ->first();

            if ($otherOpenDay) {
                throw ValidationException::withMessages([
                    'event_day' => [
                        "Day {$otherOpenDay->day_number} is already OPEN. Stop it before reopening another day.",
                    ],
                ]);
            }

            $lockedDay->update([
                'status' => EventDay::STATUS_OPEN,
                'opened_at' => Carbon::now('Asia/Manila'),
                'closed_at' => null,
                'archived_at' => null,
            ]);

            return $lockedDay->fresh();
        });
    }

    public function deleteDay(EventDay $day): Collection
    {
        return DB::transaction(function () use ($day) {
            $lockedDay = EventDay::query()
                ->lockForUpdate()
                ->findOrFail($day->id);

            if ($lockedDay->status !== EventDay::STATUS_ARCHIVED) {
                throw ValidationException::withMessages([
                    'event_day' => [
                        'Only an archived Event Day can be deleted.',
                    ],
                ]);
            }

            $event = Event::findOrFail($lockedDay->event_id);
            $lockedDay->delete();
            $this->renumberDays($event);

            return $this->listDays($event);
        });
    }

    public function renumberDays(Event $event): void
    {
        $days = EventDay::query()
            ->where('event_id', $event->id)
            ->orderBy('event_date')
            ->orderBy('id')
            ->get();

        foreach ($days as $index => $day) {
            EventDay::query()
                ->whereKey($day->id)
                ->update(['day_number' => $index + 1]);
        }
    }

    public function currentOpenDay(Event $event): ?EventDay
    {
        return EventDay::query()
            ->where('event_id', $event->id)
            ->where('status', EventDay::STATUS_OPEN)
            ->orderByDesc('event_date')
            ->first();
    }

    public function getAvailabilityStatus(Event $event): array
    {
        $systemStatus = $event->system_status
            ?? ($event->is_live
                ? Event::SYSTEM_LIVE
                : Event::SYSTEM_NOT_LIVE);

        if ($systemStatus !== Event::SYSTEM_LIVE) {
            return [
                'is_available' => false,
                'reason' => $systemStatus === Event::SYSTEM_STOPPED
                    ? 'system_stopped'
                    : 'system_not_live',
                'system_status' => $systemStatus,
                'message' => $systemStatus === Event::SYSTEM_STOPPED
                    ? 'The system has been stopped by the administrator.'
                    : 'The system is not LIVE yet.',
                'current_day' => null,
            ];
        }

        $today = Carbon::now('Asia/Manila')->toDateString();
        $todayRow = EventDay::query()
            ->where('event_id', $event->id)
            ->whereDate('event_date', $today)
            ->first();

        if (!$todayRow) {
            return [
                'is_available' => false,
                'reason' => 'no_event_day_today',
                'message' => 'No Event Day is active for today.',
                'current_day' => null,
            ];
        }

        if ($todayRow->status !== EventDay::STATUS_OPEN) {
            return [
                'is_available' => false,
                'reason' => 'closed',
                'message' => "Event Day {$todayRow->day_number} is currently closed.",
                'current_day' => $todayRow,
            ];
        }

        return [
            'is_available' => true,
            'reason' => 'open',
            'message' => null,
            'current_day' => $todayRow,
        ];
    }

    public function resolveCurrentDay(Event $event): ?EventDay
    {
        $availability = $this->getAvailabilityStatus($event);

        return $availability['is_available']
            ? $availability['current_day']
            : null;
    }
}
