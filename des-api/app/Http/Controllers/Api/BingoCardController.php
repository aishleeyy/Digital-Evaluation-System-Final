<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Participant;
use App\Services\BoothAssignmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BingoCardController extends Controller
{
    public function __construct(
        private BoothAssignmentService $boothAssignmentService
    ) {
    }

    public function generate(
        Request $request
    ): JsonResponse {
        $data =
            $request->validate([
                'participant_id' => [
                    'required',
                    'integer',
                    'min:1',
                ],
            ]);

        // Authentication middleware already resolved and verified this participant.
        $participant = $request->attributes->get('participant');
        abort_unless($participant instanceof Participant && $participant->id === (int) $data['participant_id'], 401);

        $availability = app(\App\Services\EventDayService::class)->getAvailabilityStatus($participant->event);
        if (!$availability['is_available']) {
            return response()->json([
                'error' => 'EVENT_UNAVAILABLE',
                'message' => $availability['message'],
                'availability' => $availability,
            ], 403);
        }

        $this->updateDeviceActivity(
            $participant,
            $request
        );

        /*
         * Existing participants keep the SAME
         * Bingo assignments and progress.
         *
         * But booth information such as the
         * current logo/image is read fresh.
         */
        $existingCard = $participant->bingoCard()->first();
        if ($existingCard) {
            return $this->formatCard($existingCard);
        }

        $bingoCard =
            $this
                ->boothAssignmentService
                ->assignForParticipant(
                    $participant
                );

        return $this->formatCard(
            $bingoCard,
            201
        );
    }

    public function show(
        Request $request
    ): JsonResponse {
        $data =
            $request->validate([
                'participant_id' => [
                    'required',
                    'integer',
                    'min:1',
                ],
            ]);

        // Authentication middleware already resolved and verified this participant.
        $participant = $request->attributes->get('participant');
        abort_unless($participant instanceof Participant && $participant->id === (int) $data['participant_id'], 401);

        $this->updateDeviceActivity(
            $participant,
            $request
        );

        $bingoCard =
            $participant
                ->bingoCard()
                ->with(
                    'boothAssignments.booth'
                )
                ->first();

        if (!$bingoCard) {
            return response()->json([
                'message' =>
                    'No bingo card found for this participant.',
            ], 404);
        }

        return $this->formatCard(
            $bingoCard
        );
    }

    private function updateDeviceActivity(
        Participant $participant,
        Request $request
    ): void {
        $participant->loadMissing(
            'device'
        );

        $device =
            $participant->device;

        if (!$device) {
            return;
        }

        $ipAddress =
            $request->ip();

        // Card reads should not create a write queue. IP changes are recorded immediately.
        if ($device->last_seen_at && $device->last_seen_at->greaterThan(now()->subMinute())
            && $device->last_ip_address === $ipAddress && $device->first_ip_address) {
            return;
        }

        $update = [
            'last_seen_at' =>
                now(),

            'last_ip_address' =>
                $ipAddress,
        ];

        if (
            !$device->first_ip_address
        ) {
            $update[
                'first_ip_address'
            ] =
                $ipAddress;
        }

        $device->newQuery()->whereKey($device->id)
            ->where(function ($query) use ($ipAddress) {
                $query->whereNull('last_seen_at')->orWhere('last_seen_at', '<=', now()->subMinute())
                    ->orWhereNull('last_ip_address')->orWhere('last_ip_address', '!=', $ipAddress)
                    ->orWhereNull('first_ip_address');
            })->update($update);
    }

    private function formatCard(
        $bingoCard,
        int $status = 200
    ): JsonResponse {
        /*
         * Reload current booth information.
         *
         * Therefore editing a booth image in
         * Admin does NOT require regenerating
         * the participant's Bingo card.
         */
        $bingoCard->loadMissing(
            'boothAssignments.booth'
        );

        return response()->json([
            'bingo_card_id' =>
                $bingoCard->id,

            'participant_id' =>
                $bingoCard->participant_id,

            'booths' =>
                $bingoCard
                    ->boothAssignments
                    ->map(
                        fn ($assignment) => [
                            'id' =>
                                $assignment->id,

                            'booth_id' =>
                                $assignment->booth_id,

                            'booth_name' =>
                                $assignment
                                    ->booth
                                    ->booth_name,

                            'zone' =>
                                $assignment
                                    ->booth
                                    ->zone,

                            'category' =>
                                $assignment
                                    ->booth
                                    ->category,

                            'use_custom_logo' =>
                                (bool)
                                $assignment
                                    ->booth
                                    ->use_custom_logo,

                            /*
                             * Current resolved image.
                             */
                            'logo_url' =>
                                $assignment
                                    ->booth
                                    ->display_logo,

                            'image_url' =>
                                $assignment
                                    ->booth
                                    ->display_image,

                            'status' =>
                                $assignment
                                    ->status,

                            'completion_source' =>
                                $assignment->completion_source,

                            'completed_at' =>
                                $assignment
                                    ->completed_at,
                        ]
                    ),
        ], $status);
    }
}
