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

    /**
     * Generate a Bingo card only if the participant
     * does not already have one.
     *
     * Existing participants always keep the SAME
     * Bingo card and SAME booth progress.
     */
    public function generate(
        Request $request
    ): JsonResponse {

        $data = $request->validate([
            'participant_id' => [
                'required',
                'exists:participants,id',
            ],
        ]);

        $participant =
            Participant::findOrFail(
                $data['participant_id']
            );

        /*
         * Update the participant's device activity
         * whenever generate is called.
         */
        $this->updateDeviceActivity(
            $participant,
            $request
        );

        /*
         * IMPORTANT:
         *
         * Never regenerate/reassign a Bingo card
         * when one already exists.
         */
        if (
            $participant
                ->bingoCard()
                ->exists()
        ) {

            return $this->formatCard(
                $participant->bingoCard
            );
        }

        /*
         * Only a genuinely new participant reaches
         * this point.
         */
        $bingoCard =
            $this->boothAssignmentService
                ->assignForParticipant(
                    $participant
                );

        return $this->formatCard(
            $bingoCard,
            201
        );
    }

    /**
     * Load the participant's existing Bingo card.
     *
     * Every load also updates:
     *
     * - last_seen_at
     * - last_ip_address
     *
     * and fills first_ip_address for old records
     * where it is currently null.
     */
    public function show(
        Request $request
    ): JsonResponse {

        $data = $request->validate([
            'participant_id' => [
                'required',
                'exists:participants,id',
            ],
        ]);

        $participant =
            Participant::findOrFail(
                $data['participant_id']
            );

        /*
         * This is the new part.
         *
         * Every Bingo refresh now records the latest
         * IP and activity time.
         */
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

    /**
     * Update device/IP information whenever the
     * participant accesses their Bingo.
     *
     * IP is for ADMIN REFERENCE only.
     *
     * It is NOT used as the unique participant
     * identity because multiple devices can share
     * the same Wi-Fi/public IP address.
     */
    private function updateDeviceActivity(
        Participant $participant,
        Request $request
    ): void {

        /*
         * Reload device relationship if necessary.
         */
        $participant->loadMissing(
            'device'
        );

        $device =
            $participant->device;

        if (!$device) {

            /*
             * Old participant with no device record.
             *
             * Do not create a fake device here.
             */
            return;
        }

        $ipAddress =
            $request->ip();

        $update = [
            'last_seen_at' =>
                now(),

            'last_ip_address' =>
                $ipAddress,
        ];

        /*
         * Existing participants were created before
         * first_ip_address existed.
         *
         * Populate it the first time they access the
         * Bingo after this update.
         */
        if (
            !$device->first_ip_address
        ) {

            $update[
                'first_ip_address'
            ] = $ipAddress;
        }

        $device->update(
            $update
        );
    }

    /**
     * Standard Bingo API response.
     */
    private function formatCard(
        $bingoCard,
        int $status = 200
    ): JsonResponse {

        $bingoCard->loadMissing(
            'boothAssignments.booth'
        );

        return response()->json([
            'bingo_card_id' =>
                $bingoCard->id,

            'participant_id' =>
                $bingoCard->participant_id,

            /*
             * Keep returning exactly the participant's
             * existing assignments/progress.
             */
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

                            'logo_url' =>
                                $assignment
                                    ->booth
                                    ->use_custom_logo
                                    ? $assignment
                                        ->booth
                                        ->logo_url
                                    : null,

                            'image_url' =>
                                $assignment
                                    ->booth
                                    ->display_image,

                            'qr_code' =>
                                $assignment
                                    ->booth
                                    ->qr_code,

                            'status' =>
                                $assignment
                                    ->status,

                            'completed_at' =>
                                $assignment
                                    ->completed_at,
                        ]
                    ),
        ], $status);
    }
}