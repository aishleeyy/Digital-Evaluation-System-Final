<?php

namespace App\Services;

use App\Models\Booth;
use App\Models\EvaluationQuestion;
use App\Models\Event;
use App\Models\EventDay;
use App\Models\Prize;
use App\Models\SystemLaunchAudit;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SystemLaunchService
{
    public const PRIZES_COPY = 'copy';
    public const PRIZES_EMPTY = 'empty';

    public function __construct(
        private readonly BoothAssignmentService $boothAssignmentService,
        private readonly EventDayService $eventDayService
    ) {
    }

    /**
     * Validate everything required for a safe, usable event launch.
     */
    public function validate(Event $event, ?string $prizeChoice = null): array
    {
        $issues = [];

        $this->validateEventDetails($event, $issues);
        $launchDay = $this->eventDayService->dayForLaunch($event);
        $newDay = $launchDay ? null : $this->newDayPlan($event);
        $this->validateEventDays($event, $launchDay, $newDay, $issues);
        $this->validateBooths($event, $issues);
        if ($launchDay) {
            $this->validatePrizes($this->launchDayPrizes($event, $launchDay), $launchDay, $issues);
        } elseif ($newDay) {
            $this->validateNewDayPrizes($event, $prizeChoice ?? $newDay['default_choice'], $issues);
        }
        $this->validateEvaluationQuestions($event, $issues);

        return [
            'ready' => $issues === [],
            'issues' => $issues,
            'new_day' => $newDay,
            'message' => $issues === []
                ? 'All required event information has been completed.'
                : 'System cannot go live yet. Please complete the following: '
                    . collect($issues)
                        ->pluck('message')
                        ->implode(' '),
        ];
    }

    /**
     * Launch automatically opens the Event Day scheduled for today.
     */
    public function launch(Event $event, User $admin, ?string $prizeChoice = null): array
    {
        return DB::transaction(function () use ($event, $admin, $prizeChoice) {
            $lockedEvent = Event::query()
                ->lockForUpdate()
                ->findOrFail($event->id);

            $launchDay = $this->eventDayService->dayForLaunch($lockedEvent);
            $validation = $this->validate($lockedEvent, $prizeChoice);

            if (!$validation['ready']) {
                return [
                    'already_live' => false,
                    'validation' => $validation,
                    'event' => $lockedEvent,
                    'opened_event_day' => null,
                ];
            }

            $createdDay = null;
            if (!$launchDay && $validation['new_day']) {
                $createdDay = $this->createTodaysDay(
                    $lockedEvent,
                    $validation['new_day'],
                    $prizeChoice ?? $validation['new_day']['default_choice']
                );
                $launchDay = $createdDay['day'];
            }

            $previousStatus = $lockedEvent->system_status;
            // Validation and activation use the same locked, current-date day.
            $launchDay = $launchDay
                ? EventDay::query()->whereKey($launchDay->id)->lockForUpdate()->first()
                : null;
            if (!$launchDay) {
                return [
                    'already_live' => false,
                    'validation' => $validation,
                    'event' => $lockedEvent,
                    'opened_event_day' => null,
                ];
            }
            $openedDay = $previousStatus === Event::SYSTEM_LIVE
                ? $launchDay
                : $this->eventDayService->openDayForLaunch($launchDay);
            $activatedAt = Carbon::now('Asia/Manila');

            $eventUpdates = [
                'is_live' => true,
                'system_status' => Event::SYSTEM_LIVE,
            ];

            if (!$lockedEvent->launched_at) {
                $eventUpdates['launched_at'] = $activatedAt;
                $eventUpdates['launched_by'] = $admin->id;
            } elseif ($previousStatus === Event::SYSTEM_STOPPED) {
                $eventUpdates['reopened_at'] = $activatedAt;
                $eventUpdates['reopened_by'] = $admin->id;
            }

            $lockedEvent->update($eventUpdates);

            // Repeating an already-live launch request is idempotent.
            if ($previousStatus !== Event::SYSTEM_LIVE) {
                SystemLaunchAudit::create([
                    'event_id' => $lockedEvent->id,
                    'event_day_id' => $openedDay->id,
                    'admin_id' => $admin->id,
                    'action' => SystemLaunchAudit::ACTION_LAUNCH,
                    'archive_batch_id' =>
                        $openedDay->archive_batch_id,
                    'performed_at' => $activatedAt,
                    'metadata' => [
                        'created_event_day' => $createdDay !== null,
                        'new_day_prizes' => $createdDay['prize_choice'] ?? null,
                        'reopened_event_day' => false,
                        'previous_system_status' => $previousStatus,
                        'event_day_date' => $openedDay->event_date?->toDateString(),
                    ],
                ]);
            }

            return [
                'already_live' =>
                    $previousStatus === Event::SYSTEM_LIVE,
                'validation' => $validation,
                'event' => $lockedEvent->fresh('launchedBy'),
                'opened_event_day' => $openedDay,
                'created_event_day' => $createdDay !== null,
                'prize_choice' => $createdDay['prize_choice'] ?? null,
                'prizes_added' => $createdDay['prizes_added'] ?? 0,
                'prize_source' => $validation['new_day']['copy_source'] ?? null,
                'reopened_event_day' => false,
            ];
        });
    }

    public function stop(Event $event, ?User $admin, bool $automatic = false): array
    {
        return DB::transaction(function () use ($event, $admin, $automatic) {
            $lockedEvent = Event::query()
                ->lockForUpdate()
                ->findOrFail($event->id);

            if (
                $lockedEvent->system_status
                !== Event::SYSTEM_LIVE
            ) {
                return [
                    'stopped' => false,
                    'event' => $lockedEvent,
                    'archived_event_days' => collect(),
                ];
            }

            $stoppedAt = Carbon::now('Asia/Manila');
            $archiveBatchId = 'STOP-'
                . $stoppedAt->format('Ymd-His')
                . '-'
                . Str::upper(Str::random(8));

            $openDays = EventDay::query()
                ->where('event_id', $lockedEvent->id)
                ->where('status', EventDay::STATUS_OPEN)
                ->lockForUpdate()
                ->get();

            foreach ($openDays as $day) {
                $day->update([
                    'status' => EventDay::STATUS_CLOSED,
                    'closed_at' => $stoppedAt,
                    'archive_batch_id' => $archiveBatchId,
                ]);
            }

            $stoppedDay = $openDays->first();

            $lockedEvent->update([
                'is_live' => false,
                'system_status' => Event::SYSTEM_STOPPED,
                'stopped_at' => $stoppedAt,
                'stopped_by' => $admin?->id,
                'stopped_event_day_id' => $stoppedDay?->id,
                'shutdown_batch_id' => $archiveBatchId,
            ]);

            SystemLaunchAudit::create([
                'event_id' => $lockedEvent->id,
                'event_day_id' => $stoppedDay?->id,
                'admin_id' => $admin?->id,
                'action' => SystemLaunchAudit::ACTION_STOP,
                'archive_batch_id' => $archiveBatchId,
                'performed_at' => $stoppedAt,
                'metadata' => [
                    'automatic_end_of_day' => $automatic,
                    'archived_event_day_ids' =>
                        $openDays->pluck('id')->values()->all(),
                ],
            ]);

            return [
                'stopped' => true,
                'event' => $lockedEvent->fresh(),
                'archived_event_days' => $openDays->map->fresh(),
            ];
        });
    }

    /**
     * A LIVE system whose open Event Day is dated before today (Manila) is stopped
     * automatically, so every calendar day gets its own Event Day and inventory.
     */
    public function closeExpiredDay(Event $event): bool
    {
        if (($event->system_status ?? null) !== Event::SYSTEM_LIVE) {
            return false;
        }

        $openDay = $this->eventDayService->currentOpenDay($event);
        $today = Carbon::today('Asia/Manila')->toDateString();
        if (!$openDay || $openDay->getRawOriginal('event_date') >= $today) {
            return false;
        }

        return $this->stop($event, null, true)['stopped'];
    }

    /** What launch will create when no Event Day exists for today yet. */
    public function newDayPlan(Event $event): ?array
    {
        $today = Carbon::today('Asia/Manila')->toDateString();
        $todayTaken = EventDay::query()
            ->where('event_id', $event->id)
            ->whereDate('event_date', $today)
            ->exists();
        if ($todayTaken) {
            return null;
        }

        $source = $this->copySource($event);

        return [
            'event_date' => $today,
            'day_number' => EventDay::query()
                ->where('event_id', $event->id)
                ->whereDate('event_date', '<', $today)
                ->count() + 1,
            'copy_source' => $source ? [
                'type' => $source['type'],
                'event_day_id' => $source['day']?->id,
                'day_number' => $source['day']?->day_number,
                'event_date' => $source['day']?->getRawOriginal('event_date'),
                'prize_count' => $source['prizes']->count(),
            ] : null,
            'default_choice' => $source ? self::PRIZES_COPY : self::PRIZES_EMPTY,
        ];
    }

    /** The most recent earlier day that has prizes, or prizes not tied to any day (e.g. after Archive Data). */
    private function copySource(Event $event): ?array
    {
        $today = Carbon::today('Asia/Manila')->toDateString();
        $day = EventDay::query()
            ->where('event_id', $event->id)
            ->whereDate('event_date', '<', $today)
            ->whereExists(fn ($query) => $query->selectRaw('1')->from('prizes')->whereColumn('prizes.event_day_id', 'event_days.id'))
            ->orderByDesc('event_date')
            ->first();
        if ($day) {
            return [
                'type' => 'day',
                'day' => $day,
                'prizes' => Prize::query()->where('event_day_id', $day->id)->orderBy('sort_order')->orderBy('id')->get(),
            ];
        }

        $unassigned = Prize::query()
            ->where('event_id', $event->id)
            ->whereNull('event_day_id')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return $unassigned->isEmpty() ? null : ['type' => 'unassigned', 'day' => null, 'prizes' => $unassigned];
    }

    private function createTodaysDay(Event $event, array $plan, string $prizeChoice): array
    {
        $day = EventDay::create([
            'event_id' => $event->id,
            'day_number' => $plan['day_number'],
            'event_date' => $plan['event_date'],
            'status' => EventDay::STATUS_UPCOMING,
        ]);
        $this->eventDayService->renumberDays($event);

        $added = 0;
        $source = $prizeChoice === self::PRIZES_COPY ? $this->copySource($event) : null;
        if ($source && $source['type'] === 'unassigned') {
            $added = Prize::query()->whereKey($source['prizes']->pluck('id'))->update(['event_day_id' => $day->id]);
        } elseif ($source) {
            foreach ($source['prizes'] as $prize) {
                Prize::create([
                    'event_id' => $event->id,
                    'event_day_id' => $day->id,
                    'name' => $prize->name,
                    'description' => $prize->description,
                    'type' => $prize->type,
                    'initial_inventory' => $prize->initial_inventory,
                    'current_inventory' => $prize->initial_inventory,
                    'is_unlimited' => false,
                    'probability_weight' => $prize->probability_weight,
                    'value_tier' => $prize->value_tier,
                    'is_active' => $prize->is_active,
                    'sort_order' => $prize->sort_order,
                ]);
                $added++;
            }
        }

        return ['day' => $day->fresh(), 'prize_choice' => $prizeChoice, 'prizes_added' => $added];
    }

    public function reopenDay(EventDay $eventDay, User $admin): array
    {
        return DB::transaction(function () use ($eventDay, $admin) {
            $lockedEvent = Event::query()
                ->lockForUpdate()
                ->findOrFail($eventDay->event_id);

            $reopenedDay = $this->eventDayService
                ->reopenArchivedDay($eventDay);
            $reopenedAt = Carbon::now('Asia/Manila');

            $lockedEvent->update([
                'is_live' => true,
                'system_status' => Event::SYSTEM_LIVE,
                'reopened_at' => $reopenedAt,
                'reopened_by' => $admin->id,
            ]);

            SystemLaunchAudit::create([
                'event_id' => $lockedEvent->id,
                'event_day_id' => $reopenedDay->id,
                'admin_id' => $admin->id,
                'action' => SystemLaunchAudit::ACTION_REOPEN,
                'archive_batch_id' => $reopenedDay->archive_batch_id,
                'performed_at' => $reopenedAt,
                'metadata' => [
                    'restored_existing_data' => true,
                    'row_level_reopen' => true,
                ],
            ]);

            return [
                'reopened' => true,
                'event' => $lockedEvent->fresh(),
                'event_day' => $reopenedDay,
            ];
        });
    }

    public function statusPayload(Event $event): array
    {
        $event->loadMissing([
            'launchedBy',
            'stoppedBy',
            'reopenedBy',
            'stoppedEventDay',
        ]);

        $status = $event->system_status
            ?? ($event->is_live
                ? Event::SYSTEM_LIVE
                : Event::SYSTEM_NOT_LIVE);

        return [
            'event_id' => $event->id,
            'is_live' => (bool) $event->is_live,
            'status' => $status === Event::SYSTEM_NOT_LIVE
                ? 'NOT LIVE'
                : $status,
            'launched_at' => $event->launched_at,
            'launched_by' => $event->launchedBy
                ? [
                    'id' => $event->launchedBy->id,
                    'name' => $event->launchedBy->name,
                ]
                : null,
            'stopped_at' => $event->stopped_at,
            'stopped_by' => $event->stoppedBy
                ? [
                    'id' => $event->stoppedBy->id,
                    'name' => $event->stoppedBy->name,
                ]
                : null,
            'reopened_at' => $event->reopened_at,
            'reopened_by' => $event->reopenedBy
                ? [
                    'id' => $event->reopenedBy->id,
                    'name' => $event->reopenedBy->name,
                ]
                : null,
            'shutdown_batch_id' => $event->shutdown_batch_id,
            'stopped_event_day' => $event->stoppedEventDay,
            'stopped_automatically' => $status === Event::SYSTEM_STOPPED && $event->stopped_at && !$event->stopped_by,
        ];
    }

    private function validateEventDetails(Event $event, array &$issues): void
    {
        $missingFields = collect([
            'event name' => trim((string) $event->name) === '',
            'venue' => trim((string) $event->venue) === '',
            'start date' => !$event->start_date,
            'end date' => !$event->end_date,
        ])
            ->filter()
            ->keys()
            ->values();

        if ($missingFields->isNotEmpty()) {
            $issues[] = $this->issue(
                'event_details',
                'Event Settings',
                'Complete the missing event details: '
                    . $missingFields->implode(', ')
                    . '.',
                '/admin/settings'
            );
        }

        if (
            $event->start_date
            && $event->end_date
            && $event->start_date->greaterThan($event->end_date)
        ) {
            $issues[] = $this->issue(
                'event_date_range',
                'Event Settings',
                'The event end date must be on or after the start date.',
                '/admin/settings'
            );
        }

        if ((int) $event->total_required_booths < 1) {
            $issues[] = $this->issue(
                'booth_requirement_total',
                'Event Settings',
                'The required booth total must be at least 1.',
                '/admin/settings'
            );
        }
    }

    private function validateEventDays(Event $event, ?EventDay $launchDay, ?array $newDay, array &$issues): void
    {
        $days = EventDay::query()
            ->where('event_id', $event->id)
            ->orderBy('event_date')
            ->get();

        $invalidDays = $days->filter(fn (EventDay $day) =>
            !$day->event_date
            || (int) $day->day_number < 1
            || !in_array(
                $day->status,
                [
                    EventDay::STATUS_UPCOMING,
                    EventDay::STATUS_OPEN,
                    EventDay::STATUS_CLOSED,
                    EventDay::STATUS_ARCHIVED,
                ],
                true
            )
        );

        if ($invalidDays->isNotEmpty()) {
            $issues[] = $this->issue(
                'event_days_invalid',
                'Event Days',
                $invalidDays->count()
                    . ' Event Day record(s) contain invalid or incomplete information.',
                '/admin/event-days'
            );
        }

        if (!$launchDay && !$newDay) {
            $issues[] = $this->issue(
                'event_day_archived_today',
                'Event Days',
                "Today's Event Day is archived. Reopen it from Event Day History to continue today.",
                '/admin/event-days'
            );
        }
    }

    private function validateBooths(Event $event, array &$issues): void
    {
        $activeBooths = Booth::query()
            ->where('event_id', $event->id)
            ->where('status', 'active')
            ->get();

        if ($activeBooths->isEmpty()) {
            $issues[] = $this->issue(
                'booths_missing',
                'Booths / Exhibitors',
                'No active booths or exhibitors have been configured.',
                '/admin/booths'
            );

            return;
        }

        $invalidBooths = $activeBooths->filter(fn (Booth $booth) =>
            trim((string) $booth->booth_name) === ''
            || trim((string) $booth->qr_code) === ''
            || !in_array($booth->zone, Booth::allowedZones(), true)
            || !in_array($booth->category, Booth::allowedCategories(), true)
        );

        if ($invalidBooths->isNotEmpty()) {
            $issues[] = $this->issue(
                'booths_invalid',
                'Booths / Exhibitors',
                $invalidBooths->count()
                    . ' booth(s) are missing required information or contain an invalid zone/category.',
                '/admin/booths'
            );
        }

        $requiredCount = max(1, (int) $event->total_required_booths);
        $resolvedCount = $this->boothAssignmentService
            ->resolveRequiredBooths($event)
            ->unique('id')
            ->count();

        if ($resolvedCount < $requiredCount) {
            $issues[] = $this->issue(
                'booth_configuration_incomplete',
                'Event Settings',
                "The current booth configuration can assign only {$resolvedCount} of {$requiredCount} required booths.",
                '/admin/settings'
            );
        }
    }

    private function launchDayPrizes(Event $event, EventDay $launchDay)
    {
        return Prize::query()->where('event_id', $event->id)->where('event_day_id', $launchDay->id)->get();
    }

    private function validateNewDayPrizes(Event $event, string $prizeChoice, array &$issues): void
    {
        if (!in_array($prizeChoice, [self::PRIZES_COPY, self::PRIZES_EMPTY], true)) {
            $issues[] = $this->issue('new_day_prizes_invalid', 'Prizes & Wheel', 'Choose whether to copy prizes or start the day empty.', '/admin/prizes');
            return;
        }
        // An empty day is an explicit choice: prizes are then added while LIVE from Prize Management.
        if ($prizeChoice === self::PRIZES_EMPTY) {
            return;
        }
        $source = $this->copySource($event);
        if (!$source) {
            $issues[] = $this->issue('new_day_nothing_to_copy', 'Prizes & Wheel', 'There are no earlier prizes to copy. Start today empty, or add prizes in Prize Management.', '/admin/prizes');
            return;
        }
        $copies = $source['prizes']->map(fn (Prize $prize) => (clone $prize)->forceFill(['current_inventory' => $prize->initial_inventory]));
        $this->validatePrizes($copies, null, $issues);
    }

    private function validatePrizes($prizes, ?EventDay $launchDay, array &$issues): void
    {
        $activePrizes = $prizes->filter(fn (Prize $prize) => $prize->is_active)->values();

        if ($activePrizes->isEmpty()) {
            $issues[] = $this->issue(
                'prizes_missing',
                'Prizes & Wheel',
                'No active prizes have been configured.',
                '/admin/prizes'
            );

            return;
        }

        $invalidPrizes = $activePrizes->filter(fn (Prize $prize) =>
            trim((string) $prize->name) === ''
            || $prize->is_unlimited
            || $prize->current_inventory < 0
            || $prize->current_inventory > $prize->initial_inventory
            || !in_array(
                $prize->type,
                [
                    Prize::TYPE_ACTUAL,
                    Prize::TYPE_THANK_YOU,
                ],
                true
            )
        );

        if ($invalidPrizes->isNotEmpty()) {
            $issues[] = $this->issue(
                'prizes_invalid',
                'Prizes & Wheel',
                $invalidPrizes->count()
                    . ' prize(s) are missing required information or contain invalid settings.',
                '/admin/prizes'
            );
        }

        if (!$activePrizes->contains(fn (Prize $prize) => $prize->isAvailable())) {
            $issues[] = $this->issue(
                'prizes_unavailable',
                'Prizes & Wheel',
                'No configured prize is currently available; add a finite inventory quantity, including for Thank You outcomes.',
                '/admin/prizes'
            );
        }

        if ($launchDay && !$activePrizes->contains(fn (Prize $prize) => $prize->isAvailable())) {
            $issues[] = $this->issue(
                'event_day_prizes_missing',
                'Prizes & Wheel',
                "No available prize inventory is configured for Day {$launchDay->day_number}.",
                '/admin/prizes'
            );
        }
    }

    private function validateEvaluationQuestions(Event $event, array &$issues): void
    {
        $questionCount = EvaluationQuestion::query()
            ->where('event_id', $event->id)
            ->where('is_active', true)
            ->whereNotNull('question')
            ->where('question', '!=', '')
            ->count();

        if ($questionCount === 0) {
            $issues[] = $this->issue(
                'evaluation_questions_missing',
                'Evaluations',
                'No active evaluation questions have been configured.',
                '/admin/evaluations'
            );
        }
    }

    private function issue(
        string $code,
        string $section,
        string $message,
        string $route
    ): array {
        return compact(
            'code',
            'section',
            'message',
            'route'
        );
    }
}
