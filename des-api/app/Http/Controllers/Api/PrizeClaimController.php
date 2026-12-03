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
    private const PARTICIPANT_QR_PREFIX = 'RSTW-PARTICIPANT:';
    private const SHORT_PARTICIPANT_PREFIX = 'PARTICIPANT:';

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
            $session->prize->isThankYouResult();

        $prizeName =
            $isNoPrize
                ? 'No Prize'
                : (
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
                ? 'NO PRIZE'
                : (
                    $session->claim_status === 'CLAIMED'
                    ||
                    $release?->status === 'RELEASED'
                        ? 'CLAIMED'
                        : 'UNCLAIMED'
                );

        $releaseStatus =
            $isNoPrize
                ? 'NO PRIZE'
                : (
                    $release?->status === 'RELEASED'
                        ? 'RELEASED'
                        : 'PENDING'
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
     * Scan the participant QR code or Prize Claim QR displayed on the screen/badge.
     *
     * Supported formats:
     * 1. RSTW-PRIZE:{prize_code} (shown on winning Spin screen)
     * 2. RSTW-PARTICIPANT:{participant_code} (on participant badge)
     * 3. PARTICIPANT:{participant_code}
     * 4. Raw prize_code
     * 5. Raw participant_code (e.g. 68UU3F)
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

        if ($rawValue === '') {
            return response()->json([
                'message' => 'Invalid QR code.',
            ], 422);
        }

        $session = null;
        $participant = null;

        // 1. RSTW-PRIZE: prefix
        if (str_starts_with($rawValue, self::QR_PREFIX)) {
            $prizeCode = trim(substr($rawValue, strlen(self::QR_PREFIX)));
            $session = GameSession::query()
                ->with(['participant', 'prize'])
                ->where('prize_code', $prizeCode)
                ->first();
            $participant = $session?->participant;
        }
        // 2. RSTW-PARTICIPANT: prefix
        elseif (str_starts_with($rawValue, self::PARTICIPANT_QR_PREFIX)) {
            $pCode = trim(substr($rawValue, strlen(self::PARTICIPANT_QR_PREFIX)));
            $participant = Participant::query()
                ->whereRaw('UPPER(participant_code) = ?', [strtoupper($pCode)])
                ->first();
            if ($participant) {
                $session = GameSession::query()
                    ->with(['participant', 'prize'])
                    ->where('participant_id', $participant->id)
                    ->first();
            }
        }
        // 3. PARTICIPANT: prefix
        elseif (str_starts_with($rawValue, self::SHORT_PARTICIPANT_PREFIX)) {
            $pCode = trim(substr($rawValue, strlen(self::SHORT_PARTICIPANT_PREFIX)));
            $participant = Participant::query()
                ->whereRaw('UPPER(participant_code) = ?', [strtoupper($pCode)])
                ->first();
            if ($participant) {
                $session = GameSession::query()
                    ->with(['participant', 'prize'])
                    ->where('participant_id', $participant->id)
                    ->first();
            }
        }
        // 4. Raw code fallback
        else {
            // Check prize_code first
            $session = GameSession::query()
                ->with(['participant', 'prize'])
                ->where('prize_code', $rawValue)
                ->first();

            if ($session) {
                $participant = $session->participant;
            } else {
                // Check participant_code
                $participant = Participant::query()
                    ->whereRaw('UPPER(participant_code) = ?', [strtoupper($rawValue)])
                    ->first();
                if ($participant) {
                    $session = GameSession::query()
                        ->with(['participant', 'prize'])
                        ->where('participant_id', $participant->id)
                        ->first();
                }
            }
        }

        /*
        |--------------------------------------------------------------------------
        | QR / PARTICIPANT NOT FOUND
        |--------------------------------------------------------------------------
        */
        if (!$participant && !$session) {
            return response()->json([
                'message' => 'No participant or prize claim found matching code "' . $rawValue . '".',
            ], 404);
        }

        if (!$participant && $session) {
            $participant = $session->participant;
        }

        $participantCode = $participant ? $participant->participant_code : $rawValue;

        /*
        |--------------------------------------------------------------------------
        | WHEEL HAS NOT BEEN SPUN
        |--------------------------------------------------------------------------
        */
        if (!$session || !$session->wheel_spun) {
            return response()->json([
                'message' => "Participant {$participantCode} has not completed the Spin the Wheel yet.",
                'participant_id' => $participant?->id,
                'participant_code' => $participantCode,
                'wheel_spun' => false,
            ], 409);
        }

        /*
        |--------------------------------------------------------------------------
        | THANK YOU / NO PRIZE
        |--------------------------------------------------------------------------
        */
        if (!$session->prize || $session->prize->isThankYouResult()) {
            return response()->json([
                'message' => "Participant {$participantCode} did not win a physical prize (Result: No Prize).",
                'participant_id' => $participant?->id,
                'participant_code' => $participantCode,
                'prize_name' => 'No Prize',
                'wheel_spun' => true,
            ], 409);
        }

        /*
        |--------------------------------------------------------------------------
        | CHECK IF PRIZE HAS ALREADY BEEN RELEASED
        |--------------------------------------------------------------------------
        */
        $release = PrizeRelease::query()
            ->where('participant_id', $participant->id)
            ->first();

        $prizeName = $session->prize->name;
        $isAlreadyReleased = ($release && $release->status === 'RELEASED');

        if ($isAlreadyReleased) {
            $releasedTimeStr = $release->released_at
                ? $release->released_at->format('M d, Y h:i A')
                : 'earlier';

            return response()->json([
                'verified' => true,
                'already_verified' => true,
                'already_released' => true,
                'release_status' => 'RELEASED',
                'released_at' => $release->released_at,
                'message' => "Prize '{$prizeName}' for participant {$participantCode} has ALREADY been released on {$releasedTimeStr}.",
                'participant_id' => $participant->id,
                'participant_code' => $participantCode,
                'prize_name' => $release->prize_name ?? $prizeName,
                'prize_type' => $session->prize?->type,
                'verification_status' => 'CLAIMED',
            ], 200);
        }

        /*
        |--------------------------------------------------------------------------
        | VERIFY CLAIM (IF NOT YET CLAIMED)
        |--------------------------------------------------------------------------
        */
        $wasAlreadyClaimed = ($session->claim_status === 'CLAIMED');

        if (!$wasAlreadyClaimed) {
            $session->update([
                'claim_status' => 'CLAIMED',
            ]);
        }

        return response()->json([
            'verified' => true,
            'already_verified' => $wasAlreadyClaimed,
            'already_released' => false,
            'release_status' => 'PENDING',
            'message' => "Prize '{$prizeName}' verified for participant {$participantCode}. Ready to confirm release.",
            'participant_id' => $participant->id,
            'participant_code' => $participantCode,
            'prize_name' => $prizeName,
            'prize_type' => $session->prize?->type,
            'verification_status' => 'CLAIMED',
        ]);
    }

    /**
     * Final physical prize-release confirmation.
     *
     * Once RELEASED, the backend never changes it back to PENDING.
     * If qr_value is supplied in the request, it verifies the participant/claim in the same step.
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
                    | QR VERIFICATION CHECK / ATOMIC CLAIM
                    |--------------------------------------------------------------------------
                    */
                    $qrValue = trim((string) $request->input('qr_value', ''));

                    if ($qrValue !== '') {
                        $pCode = strtoupper($participant->participant_code);
                        $inputUpper = strtoupper($qrValue);

                        if (
                            $session->prize_code === $qrValue
                            || self::QR_PREFIX . $session->prize_code === $qrValue
                            || $inputUpper === $pCode
                            || self::PARTICIPANT_QR_PREFIX . $pCode === $inputUpper
                            || self::SHORT_PARTICIPANT_PREFIX . $pCode === $inputUpper
                        ) {
                            $session->update([
                                'claim_status' => 'CLAIMED',
                            ]);
                        }
                    }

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
                    | CREATE OR REPAIR PRIZE RELEASE RECORD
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
                                "Prize '{$release->prize_name}' released to {$participant->participant_code}.",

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
}
