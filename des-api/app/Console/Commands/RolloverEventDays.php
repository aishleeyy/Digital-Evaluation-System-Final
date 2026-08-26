<?php

namespace App\Console\Commands;

use App\Models\Event;
use App\Models\EventDay;
use App\Services\EventDayService;
use Illuminate\Console\Command;

class RolloverEventDays extends Command
{
    protected $signature =
        'des:rollover-event-days';

    protected $description =
        'Updates existing event-day statuses without creating or restoring deleted event days.';

    public function handle(
        EventDayService $eventDayService
    ): int {
        Event::where('status', 'active')
            ->each(
                function (
                    Event $event
                ) use (
                    $eventDayService
                ) {
                    /*
                     * Only load event days currently stored in DB.
                     *
                     * Do NOT generate missing dates.
                     */
                    $days = $eventDayService->listDays(
                        $event
                    );

                    /*
                     * Zero event days is valid.
                     */
                    if ($days->isEmpty()) {
                        $this->info(
                            "{$event->name}: no event days configured. Nothing to roll over."
                        );

                        return;
                    }

                    /*
                     * Automatically close an OPEN day after its
                     * calendar date has passed.
                     */
                    foreach (
                        $days->where(
                            'status',
                            EventDay::STATUS_OPEN
                        ) as $day
                    ) {
                        if (
                            $day->event_date->isPast()
                            &&
                            !$day->event_date->isToday()
                        ) {
                            $eventDayService->closeDay(
                                $day
                            );

                            $this->info(
                                "Auto-closed {$event->name} Day {$day->day_number}."
                            );
                        }
                    }

                    /*
                     * Resolve only from existing event days.
                     */
                    $today =
                        $eventDayService
                            ->resolveCurrentDay(
                                $event
                            );

                    if ($today) {
                        $this->info(
                            "{$event->name}: current day is Day {$today->day_number} ({$today->status})."
                        );
                    }
                }
            );

        return self::SUCCESS;
    }
}