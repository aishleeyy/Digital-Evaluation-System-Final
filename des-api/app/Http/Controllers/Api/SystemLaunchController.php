<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\User;
use App\Services\SystemLaunchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class SystemLaunchController extends Controller
{
    public function status(
        Request $request,
        SystemLaunchService $systemLaunchService
    ): JsonResponse {
        $event = $this->activeEvent();

        if (!$event) {
            return response()->json([
                'event_id' => null,
                'is_live' => false,
                'status' => 'NOT LIVE',
                'launched_at' => null,
                'launched_by' => null,
                'message' => 'No event has been configured.',
            ]);
        }

        return response()->json(
            $systemLaunchService->statusPayload($event)
        );
    }

    public function validateLaunch(
        Request $request,
        SystemLaunchService $systemLaunchService
    ): JsonResponse {
        $event = $this->activeEvent();

        if (!$event) {
            return response()->json([
                'ready' => false,
                'issues' => [[
                    'code' => 'event_missing',
                    'section' => 'Event Settings',
                    'message' => 'No event has been configured.',
                    'route' => '/admin/settings',
                ]],
                'message' => 'System cannot go live yet. No event has been configured.',
            ], 422);
        }

        $validation = $systemLaunchService->validate($event);

        return response()->json(
            $validation,
            $validation['ready'] ? 200 : 422
        );
    }

    public function launch(
        Request $request,
        SystemLaunchService $systemLaunchService
    ): JsonResponse {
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
                'message' => 'Only an administrator can launch the system.',
            ], 403);
        }

        $event = $this->activeEvent();

        if (!$event) {
            return response()->json([
                'message' => 'System cannot go live yet. No event has been configured.',
            ], 422);
        }

        $validation = $systemLaunchService->validate($event);

        if (!$validation['ready']) {
            return response()->json($validation, 422);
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

        $result = $systemLaunchService->launch($event, $admin);

        if (!$result['validation']['ready']) {
            return response()->json(
                $result['validation'],
                422
            );
        }

        return response()->json([
            'message' => 'SYSTEM IS NOW LIVE',
            'detail' => $result['created_event_day']
                ? 'Today\'s Event Day was created and opened.'
                : ($result['reopened_event_day']
                    ? 'Today\'s archived Event Day was reopened.'
                    : 'Today\'s Event Day is already open.'),
            'status' => $systemLaunchService->statusPayload(
                $result['event']
            ),
            'opened_event_day' => $result['opened_event_day'],
        ]);
    }

    public function stop(
        Request $request,
        SystemLaunchService $systemLaunchService
    ): JsonResponse {
        $admin = $this->authenticateAdmin($request);

        if ($admin instanceof JsonResponse) {
            return $admin;
        }

        $event = $this->activeEvent();

        if (!$event) {
            return response()->json([
                'message' => 'No event has been configured.',
            ], 422);
        }

        if ($event->system_status !== Event::SYSTEM_LIVE) {
            return response()->json([
                'message' => $event->system_status === Event::SYSTEM_STOPPED
                    ? 'The system is already STOPPED.'
                    : 'The system is not LIVE.',
                'status' => $systemLaunchService->statusPayload($event),
            ], 409);
        }

        $result = $systemLaunchService->stop($event, $admin);

        if (!$result['stopped']) {
            return response()->json([
                'message' => 'The system could not be stopped because its state changed.',
                'status' => $systemLaunchService->statusPayload(
                    $result['event']
                ),
            ], 409);
        }

        return response()->json([
            'message' => 'SYSTEM STATUS: STOPPED',
            'detail' => 'Active operations were stopped and the open Event Day was archived.',
            'status' => $systemLaunchService->statusPayload(
                $result['event']
            ),
            'archived_event_days' => $result['archived_event_days'],
        ]);
    }

    private function activeEvent(): ?Event
    {
        return Event::where('status', 'active')->first()
            ?? Event::first();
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
                'message' => 'Only an administrator can perform this action.',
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
