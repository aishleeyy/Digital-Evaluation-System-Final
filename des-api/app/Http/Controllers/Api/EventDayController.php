<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\EventDay;
use App\Models\User;
use App\Services\EventDayService;
use App\Services\SystemLaunchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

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

        if ($eventDay->status !== EventDay::STATUS_ARCHIVED) {
            return response()->json([
                'message' => 'Only an archived Event Day can be deleted.',
            ], 409);
        }

        $linkedRecords = collect([
            ['participants', 'registered_event_day_id'],
            ['bingo_card_booths', 'event_day_id'],
            ['prize_releases', 'event_day_id'],
            ['manual_cards', 'event_day_id'],
        ])->contains(
            fn (array $reference) => DB::table($reference[0])
                ->where($reference[1], $eventDay->id)
                ->exists()
        );

        if ($linkedRecords) {
            return response()->json([
                'message' => 'This Event Day has participant or prize records and cannot be deleted.',
            ], 409);
        }

        $days = $this->eventDayService->deleteDay($eventDay);

        return response()->json([
            'message' => 'Archived Event Day deleted successfully.',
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
