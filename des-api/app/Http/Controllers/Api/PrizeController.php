<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\EventDay;
use App\Models\Participant;
use App\Services\PrizeReleaseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PrizeController extends Controller
{
    public function __construct(
        private PrizeReleaseService $prizeReleaseService
    ) {
    }

    /**
     * Mark the participant's already-selected Spin the Wheel prize as released.
     *
     * Prize choices are no longer hardcoded here. The prize is selected by the
     * weighted Spin the Wheel engine from the admin-managed prizes table.
     */
    public function release(
        Request $request,
        Participant $participant
    ): JsonResponse {
        $data = $request->validate([
            'event_day_id' => ['nullable', 'exists:event_days,id'],
            'prize_name' => ['nullable', 'string', 'max:255'],
        ]);

        $eventDay = !empty($data['event_day_id'])
            ? EventDay::find($data['event_day_id'])
            : null;

        $manualPrizeName = isset($data['prize_name'])
            ? trim((string) $data['prize_name'])
            : null;

        try {
            $release = $this->prizeReleaseService->release(
                $participant,
                $request->user(),
                $eventDay,
                $manualPrizeName !== '' ? $manualPrizeName : null
            );
        } catch (\RuntimeException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], 409);
        }

        return response()->json([
            'success' => true,
            'message' => "Prize '{$release->prize_name}' marked as released.",
            'prize' => [
                'name' => $release->prize_name,
                'status' => $release->status,
                'released_at' => $release->released_at,
                'released_by_admin_id' => $release->released_by_admin_id,
            ],
        ]);
    }
}
