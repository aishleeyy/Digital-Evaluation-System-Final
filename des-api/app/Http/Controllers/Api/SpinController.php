<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\GameSession;
use App\Models\Prize;
use App\Models\PrizeRelease;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Collection;

class SpinController extends Controller
{
    private const REVEAL_DELAY_MS = 4200;

    public function __construct(
        private \App\Services\EventDayService $eventDayService
    ) {
    }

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

        $event = $session->participant?->event;
        if (!$event) {
            return response()->json(['message' => 'The participant event no longer exists.'], 409);
        }
        $availability = $this->eventDayService->getAvailabilityStatus($event);
        $currentDay = $availability['is_available']
            ? $availability['current_day']
            : null;
        $choices = $currentDay
            ? $this->availablePrizes((int) $event->id, (int) $currentDay->id)
            : collect();

        $inventory = app(\App\Services\PrizeInventory::class);
        $distribution = $inventory->probabilities($choices);
        $wheelChoices = $this->spreadWheelPrizes($choices);

        $revealReady =
            $this->resultCanBeRevealed(
                $session
            );

        return response()->json([
            'pool_available' => $choices->isNotEmpty(),
            'pool_message' => $choices->isEmpty() ? 'No outcomes are currently available.' : null,
            'probability_distribution' => $choices->map(fn (Prize $prize) => [
                'prize_id' => $prize->id, 'name' => $prize->name,
                'available_quantity' => $prize->current_inventory,
                'weight' => $prize->probability_weight, 'probability_percent' => $distribution[$prize->id],
            ])->values(),
            'participant_code' =>
                $session
                    ->participant
                    ?->participant_code,

            'participation_mode' =>
                $session
                    ->participant
                    ?->is_plan_b
                        ? 'plan_b'
                        : 'digital',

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
                $wheelChoices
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
                $wheelChoices->count(),

            'event_day' => $currentDay ? [
                'day_number' => $currentDay->day_number,
                'event_date' => $currentDay->event_date?->toDateString(),
            ] : null,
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

                    // Check this participant's event, not an unrelated active event.
                    // Repeated requests above can still retrieve an existing result after closure.
                    $event = $session->participant?->event;
                    if (!$event) {
                        return ['error' => 'The participant event no longer exists.', 'status' => 409];
                    }
                    $availability = $this->eventDayService->getAvailabilityStatus($event);
                    if (!$availability['is_available']) {
                        return [
                            'error' => $availability['message'],
                            'error_code' => 'EVENT_UNAVAILABLE',
                            'availability' => $availability,
                            'status' => 403,
                        ];
                    }
                    $eventId = (int) $event->id;

                    /*
                     * Lock currently eligible prizes.
                     */
                    $inventory = app(\App\Services\PrizeInventory::class);
                    $currentDay = $availability['current_day'];
                    \App\Models\EventDay::whereKey($currentDay->id)->lockForUpdate()->firstOrFail();
                    $prizes = $inventory->available($eventId, true, (int) $currentDay->id);
                    if ($prizes->isEmpty()) {
                        return ['error' => 'All prize outcomes are out of stock.', 'status' => 409];
                    }
                    $probabilities = $inventory->probabilities($prizes);
                    $exactProbabilities = $inventory->exactProbabilities($prizes);
                    $configuration = [
                        'algorithm' => 'remaining_quantity_times_weight_v1',
                        'total_tickets' => $prizes->sum(fn (Prize $prize) => $inventory->tickets($prize)),
                        'pool' => $prizes->map(fn (Prize $prize) => [
                            'prize_id' => $prize->id, 'name' => $prize->name,
                            'value_tier' => $prize->value_tier, 'type' => $prize->type,
                            'remaining_quantity' => $prize->current_inventory,
                            'weight' => $prize->probability_weight,
                            'tickets' => $inventory->tickets($prize),
                            'probability_percent' => $probabilities[$prize->id],
                            'exact_probability_percent' => $exactProbabilities[$prize->id],
                        ])->values()->all(),
                    ];
                    $selected = $inventory->draw($prizes);

                    $wheelPrizes = $this->spreadWheelPrizes($prizes);
                    $matchingSlots = $wheelPrizes
                        ->values()
                        ->map(fn (Prize $prize, int $index) => [
                            'id' => (int) $prize->id,
                            'slot' => $index + 1,
                        ])
                        ->where('id', (int) $selected->id)
                        ->pluck('slot')
                        ->values();

                    $winningSlot = (int) (
                        $matchingSlots->isNotEmpty()
                            ? $matchingSlots[random_int(0, $matchingSlots->count() - 1)]
                            : 1
                    );

                    /*
                     * Reserve inventory immediately
                     * when the participant wins it.
                     */
                    $reserved = Prize::query()
                        ->whereKey($selected->id)
                        ->where('current_inventory', '>', 0)
                        ->decrement('current_inventory');

                    if ($reserved !== 1) {
                        return [
                            'error' => 'That outcome just went out of stock. Please spin again.',
                            'status' => 409,
                        ];
                    }

                    $isActualPrize =
                        !$selected->isThankYouResult();

                    $spunAt =
                        now();

                    DB::table('prize_draws')->insert([
                        'game_session_id' => $session->id,
                        'participant_id' => $session->participant_id,
                        'participant_code' => $session->participant->participant_code,
                        'event_id' => $eventId, 'event_day_id' => $currentDay->id,
                        'prize_id' => $selected->id, 'prize_name' => $selected->name,
                        'value_tier' => $selected->value_tier,
                        'drawn_at' => $spunAt,
                        'probability_configuration' => json_encode($configuration, JSON_THROW_ON_ERROR),
                    ]);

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

                            'event_day_id' => $currentDay->id,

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
                                $wheelPrizes->count(),

                            // Snapshot before reservation: the last unit must remain on this wheel.
                            'wheel_choices' => $wheelPrizes->values()->map(fn (Prize $prize, int $index) => [
                                'slot' => $index + 1,
                                'prize_id' => $prize->id,
                                'label' => $prize->name,
                            ])->all(),

                            'result_revealed' =>
                                false,

                            'reveal_after_ms' =>
                                self::
                                    REVEAL_DELAY_MS,

                            'result' =>
                                null,
                        ],
                    ];
                },
                5
            );

        if (
            isset(
                $result[
                    'error'
                ]
            )
        ) {
            return response()->json(array_filter([
                'message' => $result['error'],
                'error' => $result['error_code'] ?? null,
                'availability' => $result['availability'] ?? null,
            ], fn ($value) => $value !== null), $result['status']);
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
        int $eventId,
        ?int $eventDayId = null
    ) {
        return app(\App\Services\PrizeInventory::class)->available($eventId, false, $eventDayId);
    }


    /** Build one wheel slot per unit and spread each prize across the full wheel. */
    private function spreadWheelPrizes(Collection $prizes): Collection
    {
        $units = collect();
        $total = $prizes->sum(fn (Prize $prize) => max(0, (int) $prize->current_inventory));
        if ($total === 0) {
            return $units;
        }

        foreach ($prizes as $prize) {
            $quantity = max(0, $prize->current_inventory);
            for ($unit = 0; $unit < $quantity; $unit++) {
                // Evenly space each prize's units through the complete wheel.
                $units->push([
                    'position' => ($unit + 0.5) / $quantity,
                    'prize' => $prize,
                ]);
            }
        }

        return $units
            ->sortBy('position')
            ->pluck('prize')
            ->values();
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
            $prize->isThankYouResult()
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
