<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BingoCardBooth;
use App\Models\Booth;
use App\Models\Participant;
use App\Services\EventDayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ScanController extends Controller
{
    public function __construct(
        private EventDayService $eventDayService
    ) {
    }

    /**
     * Basic QR verification.
     */
    public function verify(
        Request $request
    ): JsonResponse {

        $qrInput =
            trim(
                (string)
                (
                    $request->input(
                        'qr_code'
                    )
                    ??
                    $request->input(
                        'token'
                    )
                    ??
                    $request->input(
                        'scanned_qr'
                    )
                )
            );

        $boothId =
            $request->input(
                'booth_id'
            );

        $query =
            Booth::query();

        if ($boothId) {
            $query->where(
                'id',
                $boothId
            );
        }

        if ($qrInput) {

            $query->where(
                function ($query) use (
                    $qrInput
                ) {

                    $query
                        ->where(
                            'qr_code',
                            $qrInput
                        )

                        ->orWhere(
                            'code',
                            $qrInput
                        )

                        ->orWhere(
                            'short_code',
                            $qrInput
                        );
                }
            );
        }

        $booth =
            $query->first();

        if (!$booth) {

            return response()->json(
                [
                    'valid' =>
                        false,

                    'message' =>
                        'Invalid or unrecognized QR code.',
                ],
                422
            );
        }

        return response()->json([
            'valid' =>
                true,

            'booth_id' =>
                $booth->id,

            'booth_name' =>
                $booth->booth_name,

            'zone' =>
                $booth->zone,

            'category' =>
                $booth->category,
        ]);
    }

    /**
     * Complete one Bingo slot.
     *
     * NORMAL SLOT:
     * QR must match the exact assigned booth.
     *
     * WILDCARD SLOT:
     * - any active wildcard/unconfirmed booth
     * - same event
     * - any zone
     * - one different real booth per wildcard
     */
    public function complete(
        Request $request
    ): JsonResponse {

        $request->validate([

            'participant_id' =>
                'required|exists:participants,id',

            'expected_booth_id' =>
                'required|integer',
        ]);

        $participant =
            Participant::with(
                [
                    'event',
                    'bingoCard.boothAssignments.booth',
                ]
            )
            ->findOrFail(
                $request->input(
                    'participant_id'
                )
            );

        $expectedBoothId =
            (int)
            $request->input(
                'expected_booth_id'
            );

        $scannedQr =
            trim(
                (string)
                (
                    $request->input(
                        'scanned_qr'
                    )
                    ??
                    $request->input(
                        'qr_code'
                    )
                    ??
                    $request->input(
                        'token'
                    )
                )
            );

        $bingoCard =
            $participant
                ->bingoCard;

        if (!$bingoCard) {

            return response()->json(
                [
                    'result' =>
                        'invalid',

                    'message' =>
                        'No Bingo card found for this participant.',
                ],
                404
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Find the exact Bingo slot selected by participant
        |--------------------------------------------------------------------------
        */

        $assignment =
            BingoCardBooth::with(
                [
                    'booth',
                    'scannedBooth',
                ]
            )

            ->where(
                'bingo_card_id',
                $bingoCard->id
            )

            ->where(
                'booth_id',
                $expectedBoothId
            )

            ->first();

        if (
            !$assignment
            ||
            !$assignment->booth
        ) {

            return response()->json(
                [
                    'result' =>
                        'invalid',

                    'message' =>
                        'That booth is not assigned to this participant.',
                ],
                422
            );
        }

        $expectedBooth =
            $assignment->booth;

        $isWildcardSlot =
            $expectedBooth->category
            ===
            Booth::CATEGORY_WILDCARD;

        /*
        |--------------------------------------------------------------------------
        | Already completed
        |--------------------------------------------------------------------------
        */

        if (
            $assignment->status
            ===
            'completed'
        ) {

            $completedBy =
                $assignment->scannedBooth
                ?:
                $expectedBooth;

            return response()->json([
                'result' =>
                    'already_completed',

                'message' =>
                    $isWildcardSlot

                        ? "This Wild Card is already completed with {$completedBy->booth_name}."

                        : "You already scanned {$expectedBooth->booth_name}. This stamp is already saved.",

                'booth_id' =>
                    $completedBy->id,

                'booth_name' =>
                    $completedBy->booth_name,

                'progress' =>
                    $this->progressFor(
                        $bingoCard->id
                    ),
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | Resolve scanned QR
        |--------------------------------------------------------------------------
        */

        $scannedBooth =
            $this->resolveScannedBooth(
                $scannedQr
            );

        if (!$scannedBooth) {

            return response()->json([
                'result' =>
                    'invalid',

                'message' =>
                    'Invalid QR Code.',
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | Wild Card
        |--------------------------------------------------------------------------
        */

        if ($isWildcardSlot) {

            return $this->completeWildcard(
                $participant,
                $assignment,
                $scannedBooth,
                $bingoCard->id
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Normal booth
        |--------------------------------------------------------------------------
        */

        return $this->completeNormalBooth(
            $participant,
            $assignment,
            $expectedBooth,
            $scannedBooth,
            $bingoCard->id
        );
    }

    /**
     * Complete Wild Card.
     *
     * Zone is intentionally NOT checked.
     */
    private function completeWildcard(
        Participant $participant,
        BingoCardBooth $assignment,
        Booth $scannedBooth,
        int $bingoCardId
    ): JsonResponse {

        /*
        |--------------------------------------------------------------------------
        | Wildcard eligibility
        |--------------------------------------------------------------------------
        */

        if (
            (int)
            $scannedBooth->event_id
            !==
            (int)
            $participant->event_id

            ||

            $scannedBooth->status
            !==
            'active'

            ||

            $scannedBooth->category
            !==
            Booth::CATEGORY_WILDCARD
        ) {

            return response()->json([
                'result' =>
                    'invalid',

                'scanned_booth_name' =>
                    $scannedBooth
                        ->booth_name,

                'expected_booth_name' =>
                    'Wild Card Exhibit',

                'message' =>
                    'This Wild Card can only use a participating unconfirmed/Wild Card exhibit. Any zone is allowed.',
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | Same actual booth cannot be used twice
        |--------------------------------------------------------------------------
        */

        if (
            $this->wildcardBoothAlreadyUsed(
                $bingoCardId,
                $assignment->id,
                $scannedBooth->id
            )
        ) {

            return response()->json([
                'result' =>
                    'already_completed',

                'message' =>
                    "You already used {$scannedBooth->booth_name} for another Wild Card. Please scan a different Wild Card exhibit.",

                'booth_id' =>
                    $scannedBooth->id,

                'booth_name' =>
                    $scannedBooth
                        ->booth_name,

                'progress' =>
                    $this->progressFor(
                        $bingoCardId
                    ),
            ]);
        }

        $currentDay =
            $this
                ->eventDayService
                ->resolveCurrentDay(
                    $participant->event
                );

        $completed =
            false;

        $duplicateFound =
            false;

        DB::transaction(
            function () use (
                $assignment,
                $currentDay,
                $bingoCardId,
                $scannedBooth,
                &$completed,
                &$duplicateFound
            ) {

                $locked =
                    BingoCardBooth::where(
                        'id',
                        $assignment->id
                    )

                    ->lockForUpdate()

                    ->first();

                if (
                    !$locked
                    ||
                    $locked->status
                    ===
                    'completed'
                ) {
                    return;
                }

                /*
                 * Check again while locked.
                 */
                if (
                    $this
                        ->wildcardBoothAlreadyUsed(
                            $bingoCardId,
                            $locked->id,
                            $scannedBooth->id
                        )
                ) {

                    $duplicateFound =
                        true;

                    return;
                }

                $locked->update([

                    'status' =>
                        'completed',

                    'completed_at' =>
                        now(),

                    'event_day_id' =>
                        $currentDay?->id,

                    /*
                     * Remember the ACTUAL exhibit
                     * scanned for this wildcard.
                     */
                    'scanned_booth_id' =>
                        $scannedBooth->id,
                ]);

                $completed =
                    true;
            }
        );

        if ($duplicateFound) {

            return response()->json([
                'result' =>
                    'already_completed',

                'message' =>
                    "{$scannedBooth->booth_name} was already used for another Wild Card. Please scan a different Wild Card exhibit.",

                'booth_id' =>
                    $scannedBooth->id,

                'booth_name' =>
                    $scannedBooth
                        ->booth_name,

                'progress' =>
                    $this->progressFor(
                        $bingoCardId
                    ),
            ]);
        }

        if (!$completed) {

            return response()->json([
                'result' =>
                    'already_completed',

                'message' =>
                    'This Wild Card has already been completed.',

                'progress' =>
                    $this->progressFor(
                        $bingoCardId
                    ),
            ]);
        }

        return response()->json([
            'result' =>
                'success',

            'message' =>
                "Wild Card completed with {$scannedBooth->booth_name}!",

            'booth_id' =>
                $scannedBooth->id,

            'booth_name' =>
                $scannedBooth
                    ->booth_name,

            'wildcard' =>
                true,

            'progress' =>
                $this->progressFor(
                    $bingoCardId
                ),
        ]);
    }

    /**
     * Complete normal assigned booth.
     */
    private function completeNormalBooth(
        Participant $participant,
        BingoCardBooth $assignment,
        Booth $expectedBooth,
        Booth $scannedBooth,
        int $bingoCardId
    ): JsonResponse {

        /*
         * Check whether the scanned booth was
         * already completed somewhere on this card.
         */
        $scannedAssignment =
            BingoCardBooth::where(
                'bingo_card_id',
                $bingoCardId
            )

            ->where(
                'booth_id',
                $scannedBooth->id
            )

            ->first();

        if (
            $scannedAssignment
            &&
            $scannedAssignment->status
            ===
            'completed'
        ) {

            return response()->json([
                'result' =>
                    'already_completed',

                'message' =>
                    "You already scanned {$scannedBooth->booth_name}. This stamp is already saved.",

                'booth_id' =>
                    $scannedBooth->id,

                'booth_name' =>
                    $scannedBooth
                        ->booth_name,

                'scanned_booth_name' =>
                    $scannedBooth
                        ->booth_name,

                'progress' =>
                    $this->progressFor(
                        $bingoCardId
                    ),
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | Wrong normal booth
        |--------------------------------------------------------------------------
        */

        if (
            $scannedBooth->id
            !==
            $expectedBooth->id
        ) {

            return response()->json([
                'result' =>
                    'wrong_booth',

                'scanned_booth_name' =>
                    $scannedBooth
                        ->booth_name,

                'expected_booth_name' =>
                    $expectedBooth
                        ->booth_name,

                'message' =>
                    "Wrong Booth! You scanned {$scannedBooth->booth_name} instead of {$expectedBooth->booth_name}.",
            ]);
        }

        $currentDay =
            $this
                ->eventDayService
                ->resolveCurrentDay(
                    $participant->event
                );

        DB::transaction(
            function () use (
                $assignment,
                $currentDay,
                $scannedBooth
            ) {

                $locked =
                    BingoCardBooth::where(
                        'id',
                        $assignment->id
                    )

                    ->lockForUpdate()

                    ->first();

                if (
                    $locked
                    &&
                    $locked->status
                    !==
                    'completed'
                ) {

                    $locked->update([

                        'status' =>
                            'completed',

                        'completed_at' =>
                            now(),

                        'event_day_id' =>
                            $currentDay?->id,

                        'scanned_booth_id' =>
                            $scannedBooth->id,
                    ]);
                }
            }
        );

        return response()->json([
            'result' =>
                'success',

            'message' =>
                'Booth completed!',

            'booth_id' =>
                $expectedBooth->id,

            'booth_name' =>
                $expectedBooth
                    ->booth_name,

            'progress' =>
                $this->progressFor(
                    $bingoCardId
                ),
        ]);
    }

    /**
     * Find booth from scanned QR.
     */
    private function resolveScannedBooth(
        string $scannedQr
    ): ?Booth {

        if ($scannedQr === '') {
            return null;
        }

        $booth =
            Booth::where(
                function ($query) use (
                    $scannedQr
                ) {

                    $query
                        ->where(
                            'qr_code',
                            $scannedQr
                        )

                        ->orWhere(
                            'code',
                            $scannedQr
                        )

                        ->orWhere(
                            'short_code',
                            $scannedQr
                        );
                }
            )
            ->first();

        /*
         * Support QR strings containing booth ID.
         */
        if (
            !$booth
            &&
            preg_match(
                '/DOST-RSTW-BOOTH-(\d+)/i',
                $scannedQr,
                $matches
            )
        ) {

            $booth =
                Booth::find(
                    (int)
                    $matches[1]
                );
        }

        return $booth;
    }

    /**
     * Check whether a real booth was already
     * consumed by another Wild Card slot.
     */
    private function wildcardBoothAlreadyUsed(
        int $bingoCardId,
        int $exceptAssignmentId,
        int $scannedBoothId
    ): bool {

        return BingoCardBooth::query()

            ->where(
                'bingo_card_id',
                $bingoCardId
            )

            ->where(
                'id',
                '!=',
                $exceptAssignmentId
            )

            ->where(
                'status',
                'completed'
            )

            ->where(
                function ($query) use (
                    $scannedBoothId
                ) {

                    $query->where(
                        'scanned_booth_id',
                        $scannedBoothId
                    )

                    /*
                     * Compatibility with old completed
                     * rows before scanned_booth_id existed.
                     */
                    ->orWhere(
                        function ($legacy) use (
                            $scannedBoothId
                        ) {

                            $legacy
                                ->whereNull(
                                    'scanned_booth_id'
                                )

                                ->where(
                                    'booth_id',
                                    $scannedBoothId
                                );
                        }
                    );
                }
            )

            ->exists();
    }

    /**
     * Current Bingo progress.
     */
    private function progressFor(
        int $bingoCardId
    ): array {

        $total =
            BingoCardBooth::where(
                'bingo_card_id',
                $bingoCardId
            )
            ->count();

        $completed =
            BingoCardBooth::where(
                'bingo_card_id',
                $bingoCardId
            )

            ->where(
                'status',
                'completed'
            )

            ->count();

        return [
            'completed' =>
                $completed,

            'total' =>
                $total,

            'ready_for_evaluation' =>
                $total > 0
                &&
                $completed >= $total,
        ];
    }
}