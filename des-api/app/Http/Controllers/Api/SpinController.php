<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\GameSession;
use App\Models\Prize;
use App\Models\PrizeRelease;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SpinController extends Controller
{
    private const REVEAL_DELAY_MS = 4200;

    /*
    |--------------------------------------------------------------------------
    | SPIN STATUS
    |--------------------------------------------------------------------------
    */

    public function status(
        Request $request
    ): JsonResponse {
        $code =
            strtoupper(
                trim(
                    (string)
                    $request->query(
                        'code',
                        ''
                    )
                )
            );

        $session =
            $this->sessionForCode(
                $code
            );

        if (!$session) {
            return response()->json([
                'message' =>
                    'Invalid or unknown Spin the Wheel code.',
            ], 404);
        }

        $eventId =
            (int)
            $session
                ->participant
                ->event_id;

        $choices =
            $this->availablePrizes(
                $eventId
            );

        $revealReady =
            $this->resultCanBeRevealed(
                $session
            );

        return response()->json([
            'participant_code' =>
                $session
                    ->participant
                    ?->participant_code,

            'eligible' =>
                (bool)
                $session
                    ->evaluation_id,

            'wheel_spun' =>
                (bool)
                $session
                    ->wheel_spun,

            'result_revealed' =>
                $revealReady,

            'result' =>
                $revealReady
                    ?
                    $this->publicResult(
                        $session
                    )
                    :
                    null,

            /*
             * Actual prize names are displayed
             * on the wheel.
             */
            'wheel_choices' =>
                $choices
                    ->values()
                    ->map(
                        fn (
                            Prize $prize,
                            int $index
                        ) => [
                            'slot' =>
                                $index + 1,

                            'prize_id' =>
                                $prize->id,

                            'label' =>
                                $prize->name,
                        ]
                    )
                    ->all(),

            'choice_count' =>
                $choices->count(),
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | SPIN
    |--------------------------------------------------------------------------
    */

    public function spin(
        Request $request
    ): JsonResponse {
        $data =
            $request->validate([
                'code' => [
                    'required',
                    'string',
                    'max:100',
                ],
            ]);

        $code =
            strtoupper(
                trim(
                    $data[
                        'code'
                    ]
                )
            );

        $result =
            DB::transaction(
                function () use (
                    $code
                ) {
                    /*
                     * Lock participant's GameSession.
                     */
                    $session =
                        GameSession::query()
                            ->with([
                                'participant',
                                'evaluation',
                                'prize',
                            ])
                            ->where(
                                'prize_code',
                                $code
                            )
                            ->lockForUpdate()
                            ->first();

                    if (!$session) {
                        return [
                            'error' =>
                                'Invalid or unknown Spin the Wheel code.',

                            'status' =>
                                404,
                        ];
                    }

                    /*
                     * Evaluation is required.
                     */
                    if (
                        !$session
                            ->evaluation_id
                    ) {
                        return [
                            'error' =>
                                'Evaluation must be completed before spinning.',

                            'status' =>
                                409,
                        ];
                    }

                    /*
                     * One spin only.
                     */
                    if (
                        $session
                            ->wheel_spun
                    ) {
                        $revealReady =
                            $this
                                ->resultCanBeRevealed(
                                    $session
                                );

                        return [
                            'status' =>
                                200,

                            'payload' => [
                                'success' =>
                                    true,

                                'already_spun' =>
                                    true,

                                'message' =>
                                    'This participant has already used the Spin the Wheel.',

                                'result_revealed' =>
                                    $revealReady,

                                'result' =>
                                    $revealReady
                                        ?
                                        $this
                                            ->publicResult(
                                                $session
                                            )
                                        :
                                        null,
                            ],
                        ];
                    }

                    $eventId =
                        (int)
                        $session
                            ->participant
                            ->event_id;

                    /*
                     * Lock currently eligible prizes.
                     */
                    $prizes =
                        Prize::query()
                            ->where(
                                'event_id',
                                $eventId
                            )
                            ->where(
                                'is_active',
                                true
                            )
                            ->where(
                                'probability_weight',
                                '>',
                                0
                            )
                            ->where(
                                function (
                                    $query
                                ) {
                                    $query
                                        ->where(
                                            'is_unlimited',
                                            true
                                        )
                                        ->orWhere(
                                            'current_inventory',
                                            '>',
                                            0
                                        );
                                }
                            )
                            ->orderBy(
                                'sort_order'
                            )
                            ->orderBy(
                                'id'
                            )
                            ->lockForUpdate()
                            ->get();

                    if (
                        $prizes
                            ->isEmpty()
                    ) {
                        return [
                            'error' =>
                                'No active prizes are currently available.',

                            'status' =>
                                409,
                        ];
                    }

                    $totalWeight =
                        (int)
                        $prizes->sum(
                            'probability_weight'
                        );

                    if (
                        $totalWeight <= 0
                    ) {
                        return [
                            'error' =>
                                'Prize probabilities are not configured correctly.',

                            'status' =>
                                409,
                        ];
                    }

                    /*
                    |--------------------------------------------------------------------------
                    | WEIGHTED RANDOM SELECTION
                    |--------------------------------------------------------------------------
                    */

                    $ticket =
                        random_int(
                            1,
                            $totalWeight
                        );

                    $runningWeight =
                        0;

                    $selected =
                        null;

                    $winningSlot =
                        1;

                    foreach (
                        $prizes->values()
                        as
                        $index => $prize
                    ) {
                        $runningWeight +=
                            (int)
                            $prize
                                ->probability_weight;

                        if (
                            $ticket
                            <=
                            $runningWeight
                        ) {
                            $selected =
                                $prize;

                            $winningSlot =
                                $index + 1;

                            break;
                        }
                    }

                    $selected ??=
                        $prizes
                            ->last();

                    /*
                     * Reserve inventory immediately
                     * when the participant wins it.
                     */
                    if (
                        !$selected
                            ->is_unlimited
                        &&
                        $selected
                            ->current_inventory
                        >
                        0
                    ) {
                        $selected->decrement(
                            'current_inventory'
                        );
                    }

                    $isActualPrize =
                        $selected->type
                        ===
                        Prize::TYPE_ACTUAL;

                    $spunAt =
                        now();

                    $session->update([
                        'wheel_spun' =>
                            true,

                        'spun_at' =>
                            $spunAt,

                        'prize_id' =>
                            $selected->id,

                        'claim_status' =>
                            $isActualPrize
                                ?
                                'WON'
                                :
                                'NOT_WON',
                    ]);

                    /*
                    |--------------------------------------------------------------------------
                    | PRIZE RELEASE / CLAIM RECORD
                    |--------------------------------------------------------------------------
                    |
                    | Actual prize:
                    |   UNCLAIMED until Admin physically gives the prize.
                    |
                    | No Prize / thank_you:
                    |   Automatically finalized.
                    |   No Admin action required.
                    |
                    */

                    PrizeRelease::updateOrCreate(
                        [
                            'participant_id' =>
                                $session
                                    ->participant_id,
                        ],
                        [
                            'event_id' =>
                                $eventId,

                            'event_day_id' =>
                                $session
                                    ->participant
                                    ->registered_event_day_id,

                            'prize_name' =>
                                $isActualPrize
                                    ?
                                    $selected->name
                                    :
                                    'No Prize',

                            'external_prize_reference' =>
                                (string)
                                $session->id,

                            'prize_source' =>
                                'spin_wheel',

                            'status' =>
                                $isActualPrize
                                    ?
                                    PrizeRelease::
                                        STATUS_NOT_RELEASED
                                    :
                                    PrizeRelease::
                                        STATUS_RELEASED,

                            'released_at' =>
                                $isActualPrize
                                    ?
                                    null
                                    :
                                    $spunAt,

                            'released_by_admin_id' =>
                                null,
                        ]
                    );

                    /*
                     * Never reveal result before
                     * wheel animation is complete.
                     */
                    return [
                        'status' =>
                            200,

                        'payload' => [
                            'success' =>
                                true,

                            'already_spun' =>
                                false,

                            'message' =>
                                'Spin started. Prize result will be revealed when the wheel stops.',

                            'winning_slot' =>
                                $winningSlot,

                            'choice_count' =>
                                $prizes->count(),

                            'result_revealed' =>
                                false,

                            'reveal_after_ms' =>
                                self::
                                    REVEAL_DELAY_MS,

                            'result' =>
                                null,
                        ],
                    ];
                }
            );

        if (
            isset(
                $result[
                    'error'
                ]
            )
        ) {
            return response()->json([
                'message' =>
                    $result[
                        'error'
                    ],
            ], $result['status']);
        }

        return response()->json(
            $result[
                'payload'
            ],
            $result[
                'status'
            ]
        );
    }

    /*
    |--------------------------------------------------------------------------
    | HELPERS
    |--------------------------------------------------------------------------
    */

    private function sessionForCode(
        string $code
    ): ?GameSession {
        if (
            $code === ''
        ) {
            return null;
        }

        return GameSession::with([
            'participant',
            'evaluation',
            'prize',
        ])
            ->where(
                'prize_code',
                $code
            )
            ->first();
    }

    private function availablePrizes(
        int $eventId
    ) {
        return Prize::query()
            ->where(
                'event_id',
                $eventId
            )
            ->where(
                'is_active',
                true
            )
            ->where(
                'probability_weight',
                '>',
                0
            )
            ->where(
                function (
                    $query
                ) {
                    $query
                        ->where(
                            'is_unlimited',
                            true
                        )
                        ->orWhere(
                            'current_inventory',
                            '>',
                            0
                        );
                }
            )
            ->orderBy(
                'sort_order'
            )
            ->orderBy(
                'id'
            )
            ->get();
    }

    private function resultCanBeRevealed(
        GameSession $session
    ): bool {
        if (
            !$session
                ->wheel_spun
            ||
            !$session
                ->spun_at
        ) {
            return false;
        }

        return now()
            ->greaterThanOrEqualTo(
                $session
                    ->spun_at
                    ->copy()
                    ->addMilliseconds(
                        self::
                            REVEAL_DELAY_MS
                        -
                        200
                    )
            );
    }

    private function publicResult(
        GameSession $session
    ): array {
        $session->loadMissing(
            'prize'
        );

        $prize =
            $session->prize;

        /*
         * No Prize / Thank You
         */
        if (
            !$prize
            ||
            $prize->type
            ===
            Prize::TYPE_THANK_YOU
        ) {
            return [
                'won_prize' =>
                    false,

                'prize_name' =>
                    null,

                'message' =>
                    'Thank you for participating in RSTW 2026!',
            ];
        }

        /*
         * Actual physical prize
         */
        return [
            'won_prize' =>
                true,

            'prize_name' =>
                $prize->name,

            'claim_qr_value' =>
                'RSTW-PRIZE:'
                . $session->prize_code,

            'message' =>
                "Congratulations! You won {$prize->name}!",
        ];
    }
}
