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
    public function __construct(
        private readonly BoothAssignmentService $boothAssignmentService,
        private readonly EventDayService $eventDayService
    ) {
    }

    /**
     * Validate everything required for a safe, usable event launch.
     */
    public function validate(Event $event): array
    {
        $issues = [];

        $this->validateEventDetails($event, $issues);
        $this->validateEventDays($event, $issues);
        $this->validateBooths($event, $issues);
        $this->validatePrizes($event, $issues);
        $this->validateEvaluationQuestions($event, $issues);

        return [
            'ready' => $issues === [],
            'issues' => $issues,
            'message' => $issues === []
                ? 'All required event information has been completed.'
                : 'System cannot go live yet. Please complete the following: '
                    . collect($issues)
                        ->pluck('message')
                        ->implode(' '),
        ];
    }

    /**
     * Launch always activates the Laravel server's current Philippine date.
     * Missing dates are created and archived dates are reopened in place.
     */
    public function launch(Event $event, User $admin): array
    {
        return DB::transaction(function () use ($event, $admin) {
            $lockedEvent = Event::query()
                ->lockForUpdate()
                ->findOrFail($event->id);

            $validation = $this->validate($lockedEvent);

            if (!$validation['ready']) {
                return [
                    'already_live' => false,
                    'validation' => $validation,
                    'event' => $lockedEvent,
                    'opened_event_day' => null,
                ];
            }

            $previousStatus = $lockedEvent->system_status;
            $activation = $this->eventDayService
                ->activateToday($lockedEvent);
            $activatedAt = Carbon::now('Asia/Manila');

            $eventUpdates = [
                'is_live' => true,
                'system_status' => Event::SYSTEM_LIVE,
            ];

            if (!$lockedEvent->launched_at) {
                $eventUpdates['launched_at'] = $activatedAt;
                $eventUpdates['launched_by'] = $admin->id;
            } elseif (
                $previousStatus === Event::SYSTEM_STOPPED
                || $activation['reopened']
            ) {
                $eventUpdates['reopened_at'] = $activatedAt;
                $eventUpdates['reopened_by'] = $admin->id;
            }

            $lockedEvent->update($eventUpdates);

            // Repeating an already-live launch request is idempotent: it
            // returns today's existing OPEN row without another audit event.
            if (
                $previousStatus !== Event::SYSTEM_LIVE
                || $activation['created']
                || $activation['reopened']
            ) {
                $auditAction = $activation['reopened']
                    ? SystemLaunchAudit::ACTION_REOPEN
                    : SystemLaunchAudit::ACTION_LAUNCH;

                SystemLaunchAudit::create([
                    'event_id' => $lockedEvent->id,
                    'event_day_id' => $activation['day']->id,
                    'admin_id' => $admin->id,
                    'action' => $auditAction,
                    'archive_batch_id' =>
                        $activation['day']->archive_batch_id,
                    'performed_at' => $activatedAt,
                    'metadata' => [
                        'created_event_day' => $activation['created'],
                        'reopened_event_day' => $activation['reopened'],
                        'previous_system_status' => $previousStatus,
                        'philippine_date' => $activation['date'],
                    ],
                ]);
            }

            return [
                'already_live' =>
                    $previousStatus === Event::SYSTEM_LIVE,
                'validation' => $validation,
                'event' => $lockedEvent->fresh('launchedBy'),
                'opened_event_day' => $activation['day'],
                'created_event_day' => $activation['created'],
                'reopened_event_day' => $activation['reopened'],
            ];
        });
    }

    public function stop(Event $event, User $admin): array
    {
        return DB::transaction(function () use ($event, $admin) {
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
                    'status' => EventDay::STATUS_ARCHIVED,
                    'closed_at' => $stoppedAt,
                    'archived_at' => $stoppedAt,
                    'archive_batch_id' => $archiveBatchId,
                ]);
            }

            $stoppedDay = $openDays->first();

            $lockedEvent->update([
                'is_live' => false,
                'system_status' => Event::SYSTEM_STOPPED,
                'stopped_at' => $stoppedAt,
                'stopped_by' => $admin->id,
                'stopped_event_day_id' => $stoppedDay?->id,
                'shutdown_batch_id' => $archiveBatchId,
            ]);

            SystemLaunchAudit::create([
                'event_id' => $lockedEvent->id,
                'event_day_id' => $stoppedDay?->id,
                'admin_id' => $admin->id,
                'action' => SystemLaunchAudit::ACTION_STOP,
                'archive_batch_id' => $archiveBatchId,
                'performed_at' => $stoppedAt,
                'metadata' => [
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

    private function validateEventDays(Event $event, array &$issues): void
    {
        $days = EventDay::query()
            ->where('event_id', $event->id)
            ->orderBy('event_date')
            ->get();

        if ($days->isEmpty()) {
            // Launch creates today's Philippine Event Day atomically.
            return;
        }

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

    private function validatePrizes(Event $event, array &$issues): void
    {
        $activePrizes = Prize::query()
            ->where('event_id', $event->id)
            ->where('is_active', true)
            ->get();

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
