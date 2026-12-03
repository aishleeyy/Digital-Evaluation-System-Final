<?php

namespace App\Services;

use App\Models\Event;
use App\Models\EventDay;
use App\Models\Prize;
use Carbon\Carbon;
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

    /** Return today's scheduled day; the launch transaction opens it. */
    public function dayForLaunch(Event $event): ?EventDay
    {
        return EventDay::query()
            ->where('event_id', $event->id)
            ->whereDate('event_date', Carbon::today('Asia/Manila')->toDateString())
            ->whereIn('status', [EventDay::STATUS_UPCOMING, EventDay::STATUS_OPEN, EventDay::STATUS_CLOSED])
            ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [EventDay::STATUS_OPEN])
            ->first();
    }

    /** Open today's scheduled day automatically as part of system launch. */
    public function openDayForLaunch(EventDay $day): EventDay
    {
        return DB::transaction(function () use ($day) {
            $event = Event::query()->lockForUpdate()->findOrFail($day->event_id);
            $status = $event->system_status ?? ($event->is_live ? Event::SYSTEM_LIVE : Event::SYSTEM_NOT_LIVE);
            if ($status === Event::SYSTEM_LIVE) {
                throw ValidationException::withMessages([
                    'event_day' => ['Stop the system before changing the open Event Day.'],
                ]);
            }

            $lockedDay = EventDay::query()->where('event_id', $event->id)->lockForUpdate()->findOrFail($day->id);
            if ($lockedDay->status === EventDay::STATUS_ARCHIVED) {
                throw ValidationException::withMessages([
                    'event_day' => ['Archived days must be reopened through Event Day History.'],
                ]);
            }
            if (!in_array($lockedDay->status, [EventDay::STATUS_UPCOMING, EventDay::STATUS_OPEN, EventDay::STATUS_CLOSED], true)) {
                throw ValidationException::withMessages([
                    'event_day' => ['Only today’s scheduled Event Day can be opened by launch.'],
                ]);
            }
            if ($lockedDay->getRawOriginal('event_date') !== Carbon::today('Asia/Manila')->toDateString()) {
                throw ValidationException::withMessages([
                    'event_day' => ['Only the Event Day scheduled for today can be opened by launch.'],
                ]);
            }

            // Clear any stale pre-launch selection before opening today's day.
            EventDay::query()
                ->where('event_id', $event->id)
                ->where('status', EventDay::STATUS_OPEN)
                ->where('id', '!=', $lockedDay->id)
                ->lockForUpdate()
                ->get()
                ->each(fn (EventDay $openDay) => $openDay->update([
                    'status' => EventDay::STATUS_UPCOMING,
                    'opened_at' => null,
                ]));

            $lockedDay->update([
                'status' => EventDay::STATUS_OPEN,
                'opened_at' => Carbon::now('Asia/Manila'),
                'closed_at' => null,
            ]);

            return $lockedDay->fresh();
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

            if ($lockedDay->getRawOriginal('event_date') < Carbon::today('Asia/Manila')->toDateString()) {
                throw ValidationException::withMessages([
                    'event_day' => ['An Event Day cannot be reopened after its scheduled date has passed.'],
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

            $event = Event::findOrFail($lockedDay->event_id);

            $hasActivity = collect([
                ['participants', 'registered_event_day_id'],
                ['bingo_card_booths', 'event_day_id'],
                ['prize_releases', 'event_day_id'],
                ['manual_cards', 'event_day_id'],
            ])->contains(fn (array $reference) => DB::table($reference[0])
                ->where($reference[1], $lockedDay->id)
                ->exists());

            $prizes = Prize::query()
                ->where('event_day_id', $lockedDay->id)
                ->lockForUpdate()
                ->get();
            $hasDraws = $prizes->isNotEmpty()
                && DB::table('game_sessions')->whereIn('prize_id', $prizes->pluck('id'))->exists();

            if ($hasActivity || $hasDraws) {
                throw ValidationException::withMessages([
                    'event_day' => [
                        'This Event Day has participant, scan, or prize history and cannot be deleted. Archive it to keep its history.',
                    ],
                ]);
            }

            $archive = app(EventDataArchive::class);
            foreach ($prizes as $prize) {
                $archive->archiveModel($prize, 'event_day_removed');
            }
            $archive->archiveModel($lockedDay, 'event_day_removed');
            Prize::query()->where('event_day_id', $lockedDay->id)->delete();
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

            $openDay = EventDay::query()
            ->where('event_id', $event->id)
            ->where('status', EventDay::STATUS_OPEN)
            ->orderByDesc('id')
                ->first();

        if (!$openDay) {
            return [
                'is_available' => false,
                'reason' => 'no_open_event_day',
                'message' => 'No Event Day is open. Launch the system on a scheduled Event Day to open it automatically.',
                'current_day' => null,
            ];
        }

        return [
            'is_available' => true,
            'reason' => 'open',
            'message' => null,
            'current_day' => $openDay,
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
