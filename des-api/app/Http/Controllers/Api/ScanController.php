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
    public function verify(Request $request): JsonResponse
    {
        $qrInput = trim(
            (string) (
                $request->input('qr_code')
                ?? $request->input('token')
                ?? $request->input('scanned_qr')
            )
        );

        $boothId = $request->input('booth_id');

        $query = Booth::query();

        if ($boothId) {
            $query->where('id', $boothId);
        }

        if ($qrInput) {
            $query->where(function ($query) use ($qrInput) {
                $query
                    ->where('qr_code', $qrInput)
                    ->orWhere('code', $qrInput)
                    ->orWhere('short_code', $qrInput);
            });
        }

        $booth = $query->first();

        if (!$booth) {
            return response()->json([
                'valid' => false,
                'message' => 'Invalid or unrecognized QR code.',
            ], 422);
        }

        return response()->json([
            'valid' => true,
            'booth_id' => $booth->id,
            'booth_name' => $booth->booth_name,
            'zone' => $booth->zone,
            'category' => $booth->category,
        ]);
    }

    /**
     * Complete one Bingo slot.
     *
     * NORMAL SLOT:
     * - QR must match the exact assigned booth.
     *
     * WILDCARD SLOT:
     * - can scan ANY active booth
     * - booth must belong to the same event
     * - any category is allowed
     * - any zone is allowed
     * - booth must NOT be one of the participant's assigned
     *   normal Bingo booths
     * - the same actual booth cannot complete two Wild Card slots
     */
    public function complete(Request $request): JsonResponse
    {
        $request->validate([
            'participant_id' => 'required|integer|min:1',
            'expected_booth_id' => 'required|integer',
        ]);

        $participant = $request->attributes->get('participant');
        abort_unless($participant instanceof Participant && $participant->id === (int) $request->input('participant_id'), 401);
        $participant->loadMissing(['event', 'bingoCard']);

        $expectedBoothId = (int) $request->input('expected_booth_id');

        $scannedQr = trim(
            (string) (
                $request->input('scanned_qr')
                ?? $request->input('qr_code')
                ?? $request->input('token')
            )
        );

        $bingoCard = $participant->bingoCard;

        if (!$bingoCard) {
            return response()->json([
                'result' => 'invalid',
                'message' => 'No Bingo card found for this participant.',
            ], 404);
        }

        /*
        |--------------------------------------------------------------------------
        | Find the exact Bingo slot selected by the participant
        |--------------------------------------------------------------------------
        */
        $assignment = BingoCardBooth::with([
            'booth',
            'scannedBooth',
        ])
            ->where('bingo_card_id', $bingoCard->id)
            ->where('booth_id', $expectedBoothId)
            ->first();

        if (!$assignment || !$assignment->booth) {
            return response()->json([
                'result' => 'invalid',
                'message' => 'That booth is not assigned to this participant.',
            ], 422);
        }

        $expectedBooth = $assignment->booth;

        $isWildcardSlot =
            $expectedBooth->category === Booth::CATEGORY_WILDCARD;

        /*
        |--------------------------------------------------------------------------
        | Already completed selected slot
        |--------------------------------------------------------------------------
        */
        if ($assignment->status === 'completed') {
            $completedBy =
                $assignment->scannedBooth ?: $expectedBooth;

            return response()->json([
                'result' => 'already_completed',

                'message' => $isWildcardSlot
                    ? "This Wild Card is already completed with {$completedBy->booth_name}."
                    : "You already scanned {$expectedBooth->booth_name}. This stamp is already saved.",

                'booth_id' => $completedBy->id,
                'booth_name' => $completedBy->booth_name,

                'progress' => $this->progressFor(
                    $bingoCard->id
                ),
            ]);
        }

        // Normally already stamped when the admin set the booth inactive; this covers a race with that change.
        if (!$isWildcardSlot && !$expectedBooth->isActive()) {
            $assignment->update([
                'status' => 'completed',
                'completed_at' => now(),
                'completion_source' => BingoCardBooth::SOURCE_BOOTH_INACTIVE,
                'event_day_id' => $this->eventDayService->currentOpenDay($participant->event)?->id,
            ]);

            return response()->json([
                'result' => 'inactive',
                'booth_id' => $expectedBooth->id,
                'booth_name' => $expectedBooth->booth_name,
                'message' => "{$expectedBooth->booth_name} is unavailable right now, so its stamp was added to your card automatically.",
                'progress' => $this->progressFor($bingoCard->id),
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | Resolve scanned QR
        |--------------------------------------------------------------------------
        */
        $scannedBooth = $this->resolveScannedBooth(
            $scannedQr
        );

        if (!$scannedBooth) {
            return response()->json([
                'result' => 'invalid',
                'message' => 'Invalid QR Code.',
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
     * Complete a Wild Card slot.
     *
     * A Wild Card can scan an active booth from the same event and
     * the same assigned zone as the Wild Card slot.
     *
     * Important:
     * A booth already chosen as a normal slot on this participant's
     * Bingo card cannot also be used for a Wild Card.
     *
     * The same actual booth cannot be reused for another Wild Card,
     * even when that booth is otherwise eligible.
     */
    private function completeWildcard(
        Participant $participant,
        BingoCardBooth $assignment,
        Booth $scannedBooth,
        int $bingoCardId
    ): JsonResponse {

        $wildcardBooth = $assignment->booth;

        if ($scannedBooth->zone !== $wildcardBooth->zone) {
            return response()->json([
                'result' => 'wrong_zone',
                'scanned_booth_name' => $scannedBooth->booth_name,
                'expected_zone' => $wildcardBooth->zone,
                'scanned_zone' => $scannedBooth->zone,
                'message' =>
                    "This Wild Card is assigned to {$wildcardBooth->zone}. Please scan a booth in {$wildcardBooth->zone}.",
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | Assigned normal booths cannot be used as Wild Cards
        |--------------------------------------------------------------------------
        |
        | Every assigned normal booth must be visited through its own
        | digital Bingo slot. A Wild Card must use a different booth.
        |
        */
        if (
            $this->boothIsAssignedNormalSlot(
                $bingoCardId,
                $scannedBooth->id
            )
        ) {
            return response()->json([
                'result' => 'assigned_booth',

                'scanned_booth_name' =>
                    $scannedBooth->booth_name,

                'message' =>
                    "{$scannedBooth->booth_name} is already one of the booths on your Bingo card. Please scan a different booth for this Wild Card.",
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | Wild Card eligibility
        |--------------------------------------------------------------------------
        */
        if (
            (int) $scannedBooth->event_id
                !==
            (int) $participant->event_id

            ||

            $scannedBooth->status
                !==
            'active'
        ) {
            return response()->json([
                'result' => 'invalid',

                'scanned_booth_name' =>
                    $scannedBooth->booth_name,

                'expected_booth_name' =>
                    "Any Active {$wildcardBooth->zone} Booth",

                'message' =>
                    "This Wild Card can scan any active booth from {$wildcardBooth->zone} in this event.",
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | Same actual booth cannot be used for two Wild Card slots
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
                'result' => 'already_completed',

                'message' =>
                    "You already used {$scannedBooth->booth_name} for another Wild Card. Please scan a different booth.",

                'booth_id' =>
                    $scannedBooth->id,

                'booth_name' =>
                    $scannedBooth->booth_name,

                'progress' =>
                    $this->progressFor(
                        $bingoCardId
                    ),
            ]);
        }

        $availability = $this->eventDayService->getAvailabilityStatus($participant->event);
        if (!$availability['is_available']) {
            return response()->json([
                'success' => false,
                'error' => 'EVENT_UNAVAILABLE',
                'message' => $availability['message'],
            ], 403);
        }

        $currentDay =
            $availability['current_day']
            ?? $this
                ->eventDayService
                ->resolveCurrentDay(
                    $participant->event
                );

        $completed = false;
        $duplicateFound = false;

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
                    $locked->status === 'completed'
                ) {
                    return;
                }

                /*
                 * Check again while locked to prevent two
                 * Wild Card slots from using the same booth.
                 */
                if (
                    $this->wildcardBoothAlreadyUsed(
                        $bingoCardId,
                        $locked->id,
                        $scannedBooth->id
                    )
                ) {
                    $duplicateFound = true;

                    return;
                }

                $locked->update([
                    'status' => 'completed',

                    'completed_at' => now(),

                    'event_day_id' =>
                        $currentDay?->id,

                    /*
                     * Save the ACTUAL booth scanned for this Wild Card.
                     */
                    'scanned_booth_id' =>
                        $scannedBooth->id,
                ]);

                $completed = true;
            }
        );

        if ($duplicateFound) {
            return response()->json([
                'result' => 'already_completed',

                'message' =>
                    "{$scannedBooth->booth_name} was already used for another Wild Card. Please scan a different booth.",

                'booth_id' =>
                    $scannedBooth->id,

                'booth_name' =>
                    $scannedBooth->booth_name,

                'progress' =>
                    $this->progressFor(
                        $bingoCardId
                    ),
            ]);
        }

        if (!$completed) {
            return response()->json([
                'result' => 'already_completed',

                'message' =>
                    'This Wild Card has already been completed.',

                'progress' =>
                    $this->progressFor(
                        $bingoCardId
                    ),
            ]);
        }

        return response()->json([
            'result' => 'success',

            'message' =>
                "Wild Card completed with {$scannedBooth->booth_name}!",

            'booth_id' =>
                $scannedBooth->id,

            'booth_name' =>
                $scannedBooth->booth_name,

            'wildcard' => true,

            'progress' =>
                $this->progressFor(
                    $bingoCardId
                ),
        ]);
    }

    /**
     * Complete a normal assigned booth.
     */
    private function completeNormalBooth(
        Participant $participant,
        BingoCardBooth $assignment,
        Booth $expectedBooth,
        Booth $scannedBooth,
        int $bingoCardId
    ): JsonResponse {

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
                'result' => 'wrong_booth',

                'scanned_booth_name' =>
                    $scannedBooth->booth_name,

                'expected_booth_name' =>
                    $expectedBooth->booth_name,

                'message' =>
                    "Wrong Booth! You scanned {$scannedBooth->booth_name} instead of {$expectedBooth->booth_name}.",
            ]);
        }

        $availability = $this->eventDayService->getAvailabilityStatus($participant->event);
        if (!$availability['is_available']) {
            return response()->json([
                'success' => false,
                'error' => 'EVENT_UNAVAILABLE',
                'message' => $availability['message'],
            ], 403);
        }

        $currentDay =
            $availability['current_day']
            ?? $this
                ->eventDayService
                ->resolveCurrentDay(
                    $participant->event
                );

        $completed = false;

        DB::transaction(
            function () use (
                $assignment,
                $currentDay,
                $scannedBooth,
                &$completed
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
                    $locked->status === 'completed'
                ) {
                    return;
                }

                $locked->update([
                    'status' => 'completed',

                    'completed_at' => now(),

                    'event_day_id' =>
                        $currentDay?->id,

                    'scanned_booth_id' =>
                        $scannedBooth->id,
                ]);

                $completed = true;
            }
        );

        if (!$completed) {
            return response()->json([
                'result' => 'already_completed',

                'message' =>
                    "You already scanned {$expectedBooth->booth_name}. This stamp is already saved.",

                'booth_id' =>
                    $expectedBooth->id,

                'booth_name' =>
                    $expectedBooth->booth_name,

                'progress' =>
                    $this->progressFor(
                        $bingoCardId
                    ),
            ]);
        }

        return response()->json([
            'result' => 'success',

            'message' =>
                'Booth completed!',

            'booth_id' =>
                $expectedBooth->id,

            'booth_name' =>
                $expectedBooth->booth_name,

            'progress' =>
                $this->progressFor(
                    $bingoCardId
                ),
        ]);
    }

    /**
     * Find a booth from the scanned QR value.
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
                        )

                        ->orWhereRaw(
                            'LOWER(qr_code) LIKE ?',
                            ['%-' . mb_strtolower($scannedQr)]
                        );
                }
            )
                ->first();

        /*
         * Support QR strings that contain the booth ID.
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
                    (int) $matches[1]
                );
        }

        return $booth;
    }

    /**
     * Check whether an ACTUAL booth was already used by
     * another completed Wild Card slot on the same Bingo card.
     *
     * Normal booth completions are intentionally ignored here.
     * Assigned normal booths are rejected before this check.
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
                'scanned_booth_id',
                $scannedBoothId
            )

            ->whereHas(
                'booth',
                function ($query) {

                    $query->where(
                        'category',
                        Booth::CATEGORY_WILDCARD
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

        $counts = BingoCardBooth::where('bingo_card_id', $bingoCardId)
            ->selectRaw("COUNT(*) AS total, COALESCE(SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END), 0) AS completed")
            ->first();
        $total = (int) $counts->total;
        $completed = (int) $counts->completed;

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

    /**
     * Check whether the scanned booth is one of the participant's
     * assigned normal Bingo slots.
     *
     * Wildcard placeholder assignments are excluded because they do
     * not represent a specific booth the participant must visit.
     */
    private function boothIsAssignedNormalSlot(
        int $bingoCardId,
        int $scannedBoothId
    ): bool {

        return BingoCardBooth::query()
            ->where(
                'bingo_card_id',
                $bingoCardId
            )
            ->where(
                'booth_id',
                $scannedBoothId
            )
            ->whereHas(
                'booth',
                function ($query) {
                    $query->where(
                        'category',
                        '!=',
                        Booth::CATEGORY_WILDCARD
                    );
                }
            )
            ->exists();
    }
}
