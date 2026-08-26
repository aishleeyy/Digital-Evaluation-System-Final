<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\GameSession;
use App\Models\Participant;
use App\Models\PrizeRelease;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PrizeClaimController extends Controller
{
    private const QR_PREFIX = 'RSTW-PRIZE:';

    /**
     * Admin-only status endpoint used by the Participants table.
     *
     * Verification and physical release are intentionally separate:
     *
     * Verification:
     * UNCLAIMED -> CLAIMED
     *
     * Physical Release:
     * PENDING -> RELEASED
     */
    public function status(
        Participant $participant
    ): JsonResponse {
        $session =
            GameSession::query()
                ->with('prize')
                ->where(
                    'participant_id',
                    $participant->id
                )
                ->first();

        $release =
            PrizeRelease::query()
                ->where(
                    'participant_id',
                    $participant->id
                )
                ->first();

        /*
        |--------------------------------------------------------------------------
        | NOT SPUN YET
        |--------------------------------------------------------------------------
        */

        if (
            !$session
            ||
            !$session->wheel_spun
        ) {
            return response()->json([
                'participant_id' =>
                    $participant->id,

                'participant_code' =>
                    $participant->participant_code,

                'wheel_spun' =>
                    false,

                'prize_name' =>
                    null,

                'prize_type' =>
                    null,

                'verification_status' =>
                    '—',

                'release_status' =>
                    '—',

                'released_at' =>
                    null,
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | CHECK IF NO PRIZE / THANK YOU
        |--------------------------------------------------------------------------
        */

        $isNoPrize =
            !$session->prize
            ||
            $session->prize->type ===
            'thank_you';

        $prizeName =
            $isNoPrize

                ?

                'No Prize'

                :

                (
                    $session->prize?->name

                    ??

                    $release?->prize_name

                    ??

                    'Prize'
                );

        /*
         * Older actual-prize records may already
         * be RELEASED before this QR-verification
         * feature existed.
         *
         * Treat those records as CLAIMED too.
         */
        $verificationStatus =
            $isNoPrize

                ?

                'NO PRIZE'

                :

                (
                    $session->claim_status ===
                    'CLAIMED'

                    ||

                    $release?->status ===
                    'RELEASED'

                        ?

                        'CLAIMED'

                        :

                        'UNCLAIMED'
                );

        $releaseStatus =
            $isNoPrize

                ?

                'NO PRIZE'

                :

                (
                    $release?->status ===
                    'RELEASED'

                        ?

                        'RELEASED'

                        :

                        'PENDING'
                );

        return response()->json([
            'participant_id' =>
                $participant->id,

            'participant_code' =>
                $participant->participant_code,

            'wheel_spun' =>
                true,

            'prize_name' =>
                $prizeName,

            'prize_type' =>
                $session->prize?->type,

            'verification_status' =>
                $verificationStatus,

            'release_status' =>
                $releaseStatus,

            'released_at' =>
                $release?->released_at,
        ]);
    }

    /**
     * Scan the Prize Claim QR displayed
     * on the participant Bingo page.
     *
     * QR content:
     *
     * RSTW-PRIZE:{game_session.prize_code}
     */
    public function verifyQr(
        Request $request
    ): JsonResponse {
        $data =
            $request->validate([
                'qr_value' => [
                    'required',
                    'string',
                    'max:500',
                ],
            ]);

        $rawValue =
            trim(
                (string)
                $data['qr_value']
            );

        $code =
            $this->extractPrizeCode(
                $rawValue
            );

        if (
            $code ===
            ''
        ) {
            return response()->json([
                'message' =>
                    'Invalid Prize Claim QR code.',
            ], 422);
        }

        $session =
            GameSession::query()
                ->with([
                    'participant',
                    'prize',
                ])
                ->where(
                    'prize_code',
                    $code
                )
                ->first();

        /*
        |--------------------------------------------------------------------------
        | QR DOES NOT EXIST
        |--------------------------------------------------------------------------
        */

        if (!$session) {
            return response()->json([
                'message' =>
                    'Prize Claim QR was not found.',
            ], 404);
        }

        /*
        |--------------------------------------------------------------------------
        | WHEEL HAS NOT BEEN USED
        |--------------------------------------------------------------------------
        */

        if (
            !$session->wheel_spun
        ) {
            return response()->json([
                'message' =>
                    'This participant has not completed the Spin the Wheel yet.',
            ], 409);
        }

        /*
        |--------------------------------------------------------------------------
        | THANK YOU / NO PRIZE
        |--------------------------------------------------------------------------
        */

        if (
            !$session->prize
            ||
            $session->prize->type ===
            'thank_you'
        ) {
            return response()->json([
                'message' =>
                    'This participant does not have a physical prize to claim.',
            ], 409);
        }

        /*
        |--------------------------------------------------------------------------
        | ALREADY VERIFIED
        |--------------------------------------------------------------------------
        */

        if (
            $session->claim_status ===
            'CLAIMED'
        ) {
            return response()->json([
                'verified' =>
                    true,

                'already_verified' =>
                    true,

                'message' =>
                    'This participant prize claim was already verified.',

                'participant_id' =>
                    $session->participant_id,

                'participant_code' =>
                    $session
                        ->participant
                        ?->participant_code,

                'prize_name' =>
                    $session
                        ->prize
                        ->name,

                'verification_status' =>
                    'CLAIMED',
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | VERIFY CLAIM
        |--------------------------------------------------------------------------
        */

        $session->update([
            'claim_status' =>
                'CLAIMED',
        ]);

        return response()->json([
            'verified' =>
                true,

            'already_verified' =>
                false,

            'message' =>
                'Prize claim verified successfully.',

            'participant_id' =>
                $session->participant_id,

            'participant_code' =>
                $session
                    ->participant
                    ?->participant_code,

            'prize_name' =>
                $session
                    ->prize
                    ->name,

            'verification_status' =>
                'CLAIMED',
        ]);
    }

    /**
     * Final physical prize-release confirmation.
     *
     * This is separate from QR verification.
     *
     * Once RELEASED, the backend never
     * changes it back to PENDING.
     */
    public function confirmRelease(
        Request $request,
        Participant $participant
    ): JsonResponse {
        $result =
            DB::transaction(
                function () use (
                    $request,
                    $participant
                ) {
                    $session =
                        GameSession::query()
                            ->with(
                                'prize'
                            )
                            ->where(
                                'participant_id',
                                $participant->id
                            )
                            ->lockForUpdate()
                            ->first();

                    /*
                    |--------------------------------------------------------------------------
                    | MUST HAVE USED THE WHEEL
                    |--------------------------------------------------------------------------
                    */

                    if (
                        !$session
                        ||
                        !$session->wheel_spun
                    ) {
                        return [
                            'status' =>
                                409,

                            'message' =>
                                'Participant has not completed the Spin the Wheel.',
                        ];
                    }

                    /*
                    |--------------------------------------------------------------------------
                    | NO PRIZE
                    |--------------------------------------------------------------------------
                    */

                    if (
                        !$session->prize
                        ||
                        $session
                            ->prize
                            ->type
                        ===
                        'thank_you'
                    ) {
                        return [
                            'status' =>
                                409,

                            'message' =>
                                'No physical prize needs to be released for this participant.',
                        ];
                    }

                    $release =
                        PrizeRelease::query()
                            ->where(
                                'participant_id',
                                $participant->id
                            )
                            ->lockForUpdate()
                            ->first();

                    /*
                    |--------------------------------------------------------------------------
                    | ALREADY RELEASED
                    |--------------------------------------------------------------------------
                    |
                    | Important:
                    | never allow RELEASED -> PENDING.
                    */

                    if (
                        $release
                        &&
                        $release->status ===
                        'RELEASED'
                    ) {
                        return [
                            'status' =>
                                200,

                            'payload' => [
                                'released' =>
                                    true,

                                'already_released' =>
                                    true,

                                'message' =>
                                    'This prize was already released.',

                                'participant_id' =>
                                    $participant->id,

                                'participant_code' =>
                                    $participant
                                        ->participant_code,

                                'prize_name' =>
                                    $release
                                        ->prize_name

                                    ??

                                    $session
                                        ->prize
                                        ->name,

                                'verification_status' =>
                                    'CLAIMED',

                                'release_status' =>
                                    'RELEASED',

                                'released_at' =>
                                    $release
                                        ->released_at,
                            ],
                        ];
                    }

                    /*
                    |--------------------------------------------------------------------------
                    | QR MUST BE VERIFIED FIRST
                    |--------------------------------------------------------------------------
                    */

                    if (
                        $session->claim_status !==
                        'CLAIMED'
                    ) {
                        return [
                            'status' =>
                                409,

                            'message' =>
                                'Scan and verify the participant Prize Claim QR before confirming release.',
                        ];
                    }

                    /*
                    |--------------------------------------------------------------------------
                    | REPAIR OLDER RECORD IF NECESSARY
                    |--------------------------------------------------------------------------
                    */

                    if (!$release) {
                        $release =
                            new PrizeRelease();

                        $release->participant_id =
                            $participant->id;

                        $release->event_id =
                            $participant->event_id;

                        $release->event_day_id =
                            $participant
                                ->registered_event_day_id;

                        $release->prize_name =
                            $session
                                ->prize
                                ->name;

                        $release->external_prize_reference =
                            (string)
                            $session->id;

                        $release->prize_source =
                            'spin_wheel';
                    }

                    /*
                    |--------------------------------------------------------------------------
                    | FINAL RELEASE
                    |--------------------------------------------------------------------------
                    */

                    $release->status =
                        'RELEASED';

                    $release->released_at =
                        now();

                    $release->released_by_admin_id =
                        $request
                            ->user()
                            ?->id;

                    $release->save();

                    return [
                        'status' =>
                            200,

                        'payload' => [
                            'released' =>
                                true,

                            'already_released' =>
                                false,

                            'message' =>
                                'Prize release confirmed.',

                            'participant_id' =>
                                $participant->id,

                            'participant_code' =>
                                $participant
                                    ->participant_code,

                            'prize_name' =>
                                $release
                                    ->prize_name,

                            'verification_status' =>
                                'CLAIMED',

                            'release_status' =>
                                'RELEASED',

                            'released_at' =>
                                $release
                                    ->released_at,
                        ],
                    ];
                }
            );

        if (
            isset(
                $result[
                    'payload'
                ]
            )
        ) {
            return response()->json(
                $result[
                    'payload'
                ],
                $result[
                    'status'
                ]
            );
        }

        return response()->json([
            'message' =>
                $result[
                    'message'
                ],
        ], $result['status']);
    }

    private function extractPrizeCode(
        string $qrValue
    ): string {
        /*
         * Normal QR:
         *
         * RSTW-PRIZE:ABC123...
         */
        if (
            str_starts_with(
                $qrValue,
                self::QR_PREFIX
            )
        ) {
            return trim(
                substr(
                    $qrValue,
                    strlen(
                        self::QR_PREFIX
                    )
                )
            );
        }

        /*
         * Manual fallback.
         *
         * Admin can paste the raw prize code
         * if camera scanning is unavailable.
         */
        if (
            preg_match(
                '/^[A-Za-z0-9_-]{8,100}$/',
                $qrValue
            )
            ===
            1
        ) {
            return $qrValue;
        }

        return '';
    }
}