<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\EventDay;
use App\Models\ManualCard;
use App\Models\Participant;
use App\Models\User;
use App\Services\AdminAuthorizationService;
use App\Services\BoothAssignmentService;
use App\Services\ParticipantCodeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ManualCardController extends Controller
{
    public function __construct(
        private AdminAuthorizationService $authorizationService,
        private ParticipantCodeService $participantCodeService,
        private BoothAssignmentService $boothAssignmentService,
    ) {
    }

    public function index(
        Request $request
    ): JsonResponse {
        $eventId =
            $this->resolveEventId(
                $request->filled(
                    'event_id'
                )
                    ?
                    (int)
                    $request->query(
                        'event_id'
                    )
                    :
                    null
            );

        $cards =
            ManualCard::query()
                ->with([
                    'event',
                    'eventDay',
                    'admin',
                    'participant',
                ])
                ->where(
                    'event_id',
                    $eventId
                )
                ->orderByDesc(
                    'registered_at'
                )
                ->orderByDesc(
                    'id'
                )
                ->get()
                ->map(
                    fn (
                        ManualCard $card
                    ) =>
                        $this->payload(
                            $card
                        )
                );

        return response()->json(
            $cards
        );
    }

    public function show(
        ManualCard $manualCard
    ): JsonResponse {
        $manualCard->load([
            'event',
            'eventDay',
            'admin',
            'participant',
        ]);

        return response()->json(
            $this->payload(
                $manualCard
            )
        );
    }

    public function store(
        Request $request
    ): JsonResponse {
        $data =
            $request->validate([
                'card_number' => [
                    'required',
                    'string',
                    'max:64',
                ],

                'event_day_id' => [
                    'required',
                    'integer',
                    'exists:event_days,id',
                ],

                'admin_id' => [
                    'required',
                    'integer',
                    'exists:users,id',
                ],

                'prize_name' => [
                    'required',
                    'string',
                    'max:255',
                ],

                'prize_status' => [
                    'nullable',

                    Rule::in([
                        ManualCard::
                            PRIZE_STATUS_CLAIMED,

                        ManualCard::
                            PRIZE_STATUS_UNCLAIMED,
                    ]),
                ],

                'contact_number' => [
                    'nullable',
                    'string',
                    'regex:/\A09[0-9]{9}\z/',
                ],
            ], [
                'contact_number.regex' => 'Contact No. must be exactly 11 digits starting with 09.',
            ]);

        $eventDay =
            EventDay::findOrFail(
                (int)
                $data['event_day_id']
            );

        $event =
            Event::findOrFail(
                $eventDay->event_id
            );

        $admin =
            User::query()
                ->whereKey(
                    $data['admin_id']
                )
                ->where(
                    'is_admin',
                    true
                )
                ->first();

        if (!$admin) {
            return response()->json([
                'message' =>
                    'The selected admin is not active.',
            ], 422);
        }

        $this
            ->authorizationService
            ->consumeOrFail(
                $request,
                AdminAuthorizationService::
                    ACTION_MANUAL_CREATE,
            );

        $manualCard =
            DB::transaction(
                function () use (
                    $data,
                    $eventDay,
                    $event,
                    $admin
                ) {
                    $participant =
                        Participant::create([
                            'event_id' =>
                                $event->id,

                            'participant_code' =>
                                $this
                                    ->participantCodeService
                                    ->generateFor(
                                        $event
                                    ),

                            'registered_event_day_id' =>
                                $eventDay->id,

                            'name' =>
                                null,
                        ]);

                    /*
                     * Keep the participant compatible
                     * with the normal Bingo system.
                     */
                    $this
                        ->boothAssignmentService
                        ->assignForParticipant(
                            $participant->fresh()
                        );

                    return ManualCard::create([
                        'event_id' =>
                            $event->id,

                        'participant_id' =>
                            $participant->id,

                        'event_day_id' =>
                            $eventDay->id,

                        'admin_id' =>
                            $admin->id,

                        'card_number' =>
                            trim(
                                $data[
                                    'card_number'
                                ]
                            ),

                        'prize_name' =>
                            isset(
                                $data[
                                    'prize_name'
                                ]
                            )
                            &&
                            trim(
                                (string)
                                $data[
                                    'prize_name'
                                ]
                            )
                            !==
                            ''
                                ?
                                trim(
                                    (string)
                                    $data[
                                        'prize_name'
                                    ]
                                )
                                :
                                null,

                        'prize_status' =>
                            $data[
                                'prize_status'
                            ]
                            ??
                            ManualCard::
                                PRIZE_STATUS_UNCLAIMED,

                        'contact_number' =>
                            $data['contact_number']
                            ??
                            null,

                        /*
                         * A Manual Card is the physical
                         * fallback record, so these are
                         * recorded as complete.
                         */
                        'booth_completed' =>
                            true,

                        'evaluation_completed' =>
                            false,

                        'registered_at' =>
                            now(),
                    ]);
                }
            );

        $manualCard->load([
            'event',
            'eventDay',
            'admin',
            'participant',
        ]);

        return response()->json([
            'message' =>
                'Manual Card created successfully.',

            'manual_card' =>
                $this->payload(
                    $manualCard
                ),
        ], 201);
    }

    public function update(
        Request $request,
        ManualCard $manualCard
    ): JsonResponse {
        $data =
            $request->validate([
                'card_number' => [
                    'required',
                    'string',
                    'max:64',
                ],

                'event_day_id' => [
                    'required',
                    'integer',
                    'exists:event_days,id',
                ],

                'admin_id' => [
                    'required',
                    'integer',
                    'exists:users,id',
                ],

                'prize_name' => [
                    'required',
                    'string',
                    'max:255',
                ],

                'prize_status' => [
                    'nullable',

                    Rule::in([
                        ManualCard::
                            PRIZE_STATUS_CLAIMED,

                        ManualCard::
                            PRIZE_STATUS_UNCLAIMED,
                    ]),
                ],

                'contact_number' => [
                    'nullable',
                    'string',
                    'regex:/\A09[0-9]{9}\z/',
                ],
            ], [
                'contact_number.regex' => 'Contact No. must be exactly 11 digits starting with 09.',
            ]);

        $eventDay =
            EventDay::findOrFail(
                (int)
                $data['event_day_id']
            );

        if (
            (int)
            $eventDay->event_id
            !==
            (int)
            $manualCard->event_id
        ) {
            return response()->json([
                'message' =>
                    'A Manual Card cannot be moved to a different event.',
            ], 422);
        }

        $admin =
            User::query()
                ->whereKey(
                    $data['admin_id']
                )
                ->where(
                    'is_admin',
                    true
                )
                ->first();

        if (!$admin) {
            return response()->json([
                'message' =>
                    'The selected admin is not active.',
            ], 422);
        }

        if (
            $manualCard->prize_status
            ===
            ManualCard::PRIZE_STATUS_CLAIMED
            &&
            ($data['prize_status'] ?? null)
            ===
            ManualCard::PRIZE_STATUS_UNCLAIMED
        ) {
            return response()->json([
                'message' => 'A released prize cannot be changed back to Pending.',
            ], 409);
        }

        $this
            ->authorizationService
            ->consumeOrFail(
                $request,
                AdminAuthorizationService::
                    ACTION_MANUAL_UPDATE,
                $manualCard->id,
            );

        DB::transaction(
            function () use (
                $manualCard,
                $data,
                $eventDay,
                $admin
            ) {
                $manualCard->update([
                    'card_number' =>
                        trim(
                            $data[
                                'card_number'
                            ]
                        ),

                    'event_day_id' =>
                        $eventDay->id,

                    'admin_id' =>
                        $admin->id,

                    'prize_name' =>
                        isset(
                            $data[
                                'prize_name'
                            ]
                        )
                        &&
                        trim(
                            (string)
                            $data[
                                'prize_name'
                            ]
                        )
                        !==
                        ''
                            ?
                            trim(
                                (string)
                                $data[
                                    'prize_name'
                                ]
                            )
                            :
                            null,

                    'prize_status' =>
                        $data[
                            'prize_status'
                        ]
                        ??
                        ManualCard::
                            PRIZE_STATUS_UNCLAIMED,

                    'contact_number' =>
                        $data['contact_number']
                        ??
                        null,

                    'booth_completed' =>
                        true,

                    'evaluation_completed' =>
                        (bool) $manualCard->evaluation_completed,
                ]);

                $manualCard
                    ->participant
                    ?->update([
                        'registered_event_day_id' =>
                            $eventDay->id,
                    ]);
            }
        );

        $manualCard =
            $manualCard
                ->fresh()
                ->load([
                    'event',
                    'eventDay',
                    'admin',
                    'participant',
                ]);

        return response()->json([
            'message' =>
                'Manual Card updated successfully.',

            'manual_card' =>
                $this->payload(
                    $manualCard
                ),
        ]);
    }

    public function destroy(
        Request $request,
        ManualCard $manualCard
    ): JsonResponse {
        $this
            ->authorizationService
            ->consumeOrFail(
                $request,
                AdminAuthorizationService::
                    ACTION_MANUAL_DELETE,
                $manualCard->id,
            );

        /*
         * Preserve historical linked
         * participant records.
         */
        $manualCard->delete();

        return response()->json([
            'message' =>
                'Manual Card removed. Linked participant history was preserved.',
        ]);
    }

    public function releasePrize(
        ManualCard $manualCard
    ): JsonResponse {
        if (
            $manualCard->prize_status
            ===
            ManualCard::PRIZE_STATUS_CLAIMED
        ) {
            return response()->json([
                'message' => 'This prize was already released.',
            ], 409);
        }

        $manualCard->update([
            'prize_status' => ManualCard::PRIZE_STATUS_CLAIMED,
        ]);

        return response()->json([
            'message' => 'Prize release confirmed.',
            'manual_card' => $this->payload(
                $manualCard->fresh()->load(['event', 'eventDay', 'admin', 'participant'])
            ),
        ]);
    }

    private function payload(
        ManualCard $card
    ): array {
        $participant =
            $card->participant;

        $requiredBooths =
            (int) (
                $card
                    ->event
                    ?->total_required_booths
                ??
                10
            );

        if (
            $requiredBooths <= 0
        ) {
            $requiredBooths =
                10;
        }

        $boothCompleted =
            (bool)
            $card->booth_completed;

        $evaluationCompleted =
            (bool)
            $card->evaluation_completed;

        return [
            'id' =>
                $card->id,

            'card_number' =>
                $card->card_number,

            'registered_at' =>
                $card->registered_at,

            'prize' =>
                $card->prize_name,

            'prize_status' =>
                $card->prize_status,

            'contact_number' =>
                $card->contact_number,

            'participant' =>
                $participant
                    ?
                    [
                        'id' =>
                            $participant->id,

                        'participant_code' =>
                            $participant
                                ->participant_code,
                    ]
                    :
                    null,

            'event_day' =>
                $card->eventDay
                    ?
                    [
                        'id' =>
                            $card
                                ->eventDay
                                ->id,

                        'day_number' =>
                            $card
                                ->eventDay
                                ->day_number,

                        'event_date' =>
                            $card
                                ->eventDay
                                ->event_date,

                        'status' =>
                            $card
                                ->eventDay
                                ->status,
                    ]
                    :
                    null,

            'booth_progress' => [
                'completed' =>
                    $boothCompleted
                        ?
                        $requiredBooths
                        :
                        0,

                'total' =>
                    $requiredBooths,

                'is_complete' =>
                    $boothCompleted,

                'label' =>
                    (
                        $boothCompleted
                            ?
                            $requiredBooths
                            :
                            0
                    )
                    .
                    '/'
                    .
                    $requiredBooths,
            ],

            'evaluation_progress' => [
                'completed' =>
                    $evaluationCompleted,

                'label' =>
                    $evaluationCompleted
                        ?
                        'Complete'
                        :
                        'Pending',

                'submitted_at' =>
                    null,
            ],

            'admin' =>
                $card->admin
                    ?
                    [
                        'id' =>
                            $card
                                ->admin
                                ->id,

                        'name' =>
                            $card
                                ->admin
                                ->name,

                        'email' =>
                            $card
                                ->admin
                                ->email,

                        'active' =>
                            (bool)
                            $card
                                ->admin
                                ->is_admin,
                    ]
                    :
                    null,
        ];
    }

    private function resolveEventId(
        ?int $requestedEventId
    ): int {
        if (
            $requestedEventId
        ) {
            return $requestedEventId;
        }

        return (int) (
            Event::query()
                ->where(
                    'status',
                    'active'
                )
                ->value('id')
            ??
            Event::query()
                ->orderBy('id')
                ->value('id')
            ??
            1
        );
    }
}
