<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\EventDay;
use App\Models\User;
use App\Services\AdminAuthorizationService;
use App\Services\EventDayService;
use App\Services\SystemLaunchService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class EventDayController extends Controller
{
    public function __construct(
        private readonly EventDayService $eventDayService
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $eventId = (int) $request->query('event_id')
            ?: (Event::where('status', 'active')->value('id')
                ?? Event::first()?->id);

        $event = Event::findOrFail($eventId);

        return response()->json(
            $this->eventDayService->listDays($event)
        );
    }

    public function store(Request $request, AdminAuthorizationService $authorizationService): JsonResponse
    {
        $data = $request->validate([
            'event_id' => ['required', 'integer', 'exists:events,id'],
            'event_date' => ['required', 'date_format:Y-m-d'],
        ]);

        if ($data['event_date'] < now('Asia/Manila')->toDateString()) {
            throw ValidationException::withMessages([
                'event_date' => ['Past dates cannot be added as a new Event Day. Choose today or a future date.'],
            ]);
        }

        $day = DB::transaction(function () use ($data, $request, $authorizationService) {
            $event = Event::query()->lockForUpdate()->findOrFail($data['event_id']);

            // The event row lock serializes day creation for this event, so
            // duplicate calendar dates cannot slip through concurrent requests.
            $dateAlreadyAssigned = EventDay::query()
                ->where('event_id', $event->id)
                ->whereDate('event_date', $data['event_date'])
                ->exists();
            if ($dateAlreadyAssigned) {
                throw ValidationException::withMessages([
                    'event_date' => ['An Event Day already exists for this date. Choose a different date.'],
                ]);
            }

            $authorizationService->consumeOrFail($request, AdminAuthorizationService::ACTION_EVENT_DAY_CREATE);

            $day = EventDay::create([
                'event_id' => $event->id,
                'day_number' => (int) EventDay::where('event_id', $event->id)->max('day_number') + 1,
                'event_date' => $data['event_date'],
                'status' => EventDay::STATUS_UPCOMING,
                'opened_at' => null,
            ]);
            $this->eventDayService->renumberDays($event);

            return $day->fresh();
        });

        return response()->json([
            'message' => 'Event Day added. Add its prize inventory separately before launching.',
            'event_day' => $day,
        ], 201);
    }

    public function reopen(
        Request $request,
        EventDay $eventDay,
        SystemLaunchService $systemLaunchService
    ): JsonResponse {
        $admin = $this->authenticateAdmin($request);

        if ($admin instanceof JsonResponse) {
            return $admin;
        }

        $result = $systemLaunchService->reopenDay(
            $eventDay,
            $admin
        );

        return response()->json([
            'message' => 'Event Day reopened successfully.',
            'event_day' => $result['event_day'],
            'status' => $systemLaunchService->statusPayload(
                $result['event']
            ),
        ]);
    }

    public function archive(
        Request $request,
        EventDay $eventDay
    ): JsonResponse {
        $admin = $request->user();

        if (!$admin instanceof User || !$admin->is_admin) {
            return response()->json([
                'message' => 'Only an administrator can archive an Event Day.',
            ], 403);
        }

        $event = Event::findOrFail($eventDay->event_id);
        $systemStatus = $event->system_status ?? ($event->is_live ? Event::SYSTEM_LIVE : Event::SYSTEM_NOT_LIVE);

        if ($systemStatus === Event::SYSTEM_LIVE && $eventDay->status === EventDay::STATUS_OPEN) {
            return response()->json([
                'message' => 'Stop the system before archiving the active Event Day.',
            ], 422);
        }

        $eventDay->update([
            'status' => EventDay::STATUS_ARCHIVED,
            'archived_at' => Carbon::now('Asia/Manila'),
        ]);

        $eventDate = $eventDay->event_date instanceof \DateTimeInterface
            ? $eventDay->event_date->format('Y-m-d')
            : (string) $eventDay->event_date;

        return response()->json([
            'message' => "Day {$eventDay->day_number} ({$eventDate}) has been archived.",
            'event_day' => $eventDay->fresh(),
            'event_days' => $this->eventDayService->listDays($event),
        ]);
    }

    public function restore(
        Request $request,
        EventDay $eventDay
    ): JsonResponse {
        $admin = $request->user();

        if (!$admin instanceof User || !$admin->is_admin) {
            return response()->json([
                'message' => 'Only an administrator can restore an Event Day.',
            ], 403);
        }

        if ($eventDay->status !== EventDay::STATUS_ARCHIVED) {
            return response()->json([
                'message' => 'Only an archived Event Day can be restored.',
            ], 422);
        }

        $event = Event::findOrFail($eventDay->event_id);
        $today = Carbon::today('Asia/Manila')->toDateString();
        $eventDate = $eventDay->getRawOriginal('event_date')
            ?: ($eventDay->event_date instanceof \DateTimeInterface
                ? $eventDay->event_date->format('Y-m-d')
                : (string) $eventDay->event_date);

        if ($eventDate < $today) {
            $newStatus = EventDay::STATUS_CLOSED;
        } else {
            $newStatus = EventDay::STATUS_UPCOMING;
        }

        $eventDay->update([
            'status' => $newStatus,
            'archived_at' => null,
        ]);

        return response()->json([
            'message' => "Day {$eventDay->day_number} ({$eventDate}) has been restored.",
            'event_day' => $eventDay->fresh(),
            'event_days' => $this->eventDayService->listDays($event),
        ]);
    }

    public function destroy(
        Request $request,
        EventDay $eventDay
    ): JsonResponse {
        $admin = $request->user();

        if (!$admin instanceof User || !$admin->is_admin) {
            return response()->json([
                'message' => 'Only an administrator can delete an Event Day.',
            ], 403);
        }

        $days = $this->eventDayService->deleteDay($eventDay);

        return response()->json([
            'message' => 'Event Day and its unused prize setup were deleted. The removed setup is preserved in the system archive.',
            'event_days' => $days,
        ]);
    }

    private function authenticateAdmin(
        Request $request
    ): User|JsonResponse {
        $data = $request->validate([
            'password' => [
                'required',
                'string',
                'max:255',
            ],
        ]);

        $admin = $request->user();

        if (!$admin instanceof User || !$admin->is_admin) {
            return response()->json([
                'message' => 'Only an administrator can reopen an Event Day.',
            ], 403);
        }

        if (!Hash::check($data['password'], $admin->password)) {
            return response()->json([
                'message' => 'The admin password is incorrect.',
                'errors' => [
                    'password' => [
                        'The admin password is incorrect.',
                    ],
                ],
            ], 422);
        }

        return $admin;
    }
}
