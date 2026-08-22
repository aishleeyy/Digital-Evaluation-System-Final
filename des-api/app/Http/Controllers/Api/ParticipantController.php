<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Participant;
use App\Models\ParticipantDevice;
use App\Models\ParticipantSession;
use App\Services\BoothAssignmentService;
use App\Services\BoothProgressService;
use App\Services\DeviceIdentityService;
use App\Services\EventDayService;
use App\Services\ParticipantCodeService;
use App\Services\PrizeReleaseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ParticipantController extends Controller
{
    public function __construct(
        private DeviceIdentityService $deviceIdentityService,
        private ParticipantCodeService $participantCodeService,
        private EventDayService $eventDayService,
        private BoothAssignmentService $boothAssignmentService,
        private BoothProgressService $boothProgressService,
        private PrizeReleaseService $prizeReleaseService,
    ) {
    }

    /**
     * Main participant entry point.
     *
     * device_id:
     * Per-browser random UUID.
     *
     * hardware_id:
     * Best-effort cross-browser fingerprint.
     *
     * The fingerprint is NOT MAC / IMEI / serial number.
     */
    public function register(
        Request $request
    ): JsonResponse {

        $data =
            $request->validate([

                'event_id' => [
                    'required',
                    'exists:events,id'
                ],

                'device_id' => [
                    'required',
                    'string',
                    'min:8',
                    'max:255'
                ],

                'hardware_id' => [
                    'nullable',
                    'string',
                    'max:255'
                ],

                'name' => [
                    'nullable',
                    'string',
                    'max:255'
                ],

                'email' => [
                    'nullable',
                    'email',
                    'max:255'
                ],

                'contact_number' => [
                    'nullable',
                    'string',
                    'max:50'
                ],

                'organization' => [
                    'nullable',
                    'string',
                    'max:255'
                ],

                'sector' => [
                    'nullable',
                    'string',
                    'max:100'
                ],

                'gender' => [
                    'nullable',
                    'string',
                    'max:50'
                ],

                'age_group' => [
                    'nullable',
                    'string',
                    'max:50'
                ],

                'region' => [
                    'nullable',
                    'string',
                    'max:100'
                ],
            ]);

        $event =
            Event::findOrFail(
                $data['event_id']
            );

        $currentDay =
            $this->eventDayService
                ->resolveCurrentDay(
                    $event
                );

        $clientIp =
            $this->clientIp(
                $request
            );

        /*
        |--------------------------------------------------------------------------
        | Resolve existing / new participant
        |--------------------------------------------------------------------------
        */

        $result =
            $this->deviceIdentityService
                ->findOrRegisterParticipant(

                    $event,

                    $data[
                        'device_id'
                    ],

                    $data[
                        'hardware_id'
                    ]
                    ??
                    null,

                    [
                        'registered_event_day_id' =>
                            $currentDay?->id,

                        'name' =>
                            $data['name']
                            ??
                            null,

                        'email' =>
                            $data['email']
                            ??
                            null,

                        'contact_number' =>
                            $data[
                                'contact_number'
                            ]
                            ??
                            null,

                        'organization' =>
                            $data[
                                'organization'
                            ]
                            ??
                            null,

                        'sector' =>
                            $data['sector']
                            ??
                            null,

                        'gender' =>
                            $data['gender']
                            ??
                            null,

                        'age_group' =>
                            $data[
                                'age_group'
                            ]
                            ??
                            null,

                        'region' =>
                            $data['region']
                            ??
                            null,
                    ],

                    $clientIp
                );

        /*
        |--------------------------------------------------------------------------
        | Ambiguous identity
        |--------------------------------------------------------------------------
        |
        | Important:
        |
        | DO NOT create another participant.
        |
        */

        if (
            (
                $result['status']
                ??
                null
            )
            ===
            'ambiguous'
            ||
            !$result['participant']
        ) {
            return response()->json(
                [
                    'message' =>
                        'This browser looks similar to more than one existing participation. No new participant was created. Please ask event staff for assistance.',

                    'code' =>
                        'DEVICE_MATCH_AMBIGUOUS',

                    'match_type' =>
                        $result[
                            'match_type'
                        ]
                        ??
                        'unknown',
                ],
                409
            );
        }

        /** @var Participant $participant */
        $participant =
            $result['participant'];

        /*
        |--------------------------------------------------------------------------
        | Participant code
        |--------------------------------------------------------------------------
        */

        if (
            !$participant
                ->participant_code
        ) {
            $participant->update([
                'participant_code' =>
                    $this
                        ->participantCodeService
                        ->generateFor(
                            $event
                        ),
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | Session
        |--------------------------------------------------------------------------
        */

        $session =
            $participant->session;

        if (!$session) {

            $session =
                $participant
                    ->session()
                    ->create([

                        'session_token' =>
                            Str::random(
                                48
                            ),

                        'is_active' =>
                            true,

                        'last_active_at' =>
                            now(),
                    ]);

        } else {

            $session->update([

                'last_active_at' =>
                    now(),

                'is_active' =>
                    true,
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | Bingo card
        |--------------------------------------------------------------------------
        |
        | NEVER make another Bingo card for the same
        | participant.
        |
        */

        if (
            !$participant
                ->bingoCard()
                ->exists()
        ) {
            $this
                ->boothAssignmentService
                ->assignForParticipant(
                    $participant->fresh()
                );
        }

        $participant =
            $participant->fresh();

        return response()->json(

            $this->buildIdentityPayload(

                $participant,

                $result[
                    'match_type'
                ]
                ??
                null
            ),

            $result[
                'is_returning'
            ]
                ? 200
                : 201
        );
    }

    /**
     * Resume by session token.
     */
    public function resume(
        Request $request
    ): JsonResponse {

        $data =
            $request->validate([

                'session_token' => [
                    'required',
                    'string'
                ],
            ]);

        $session =
            ParticipantSession::query()

                ->where(
                    'session_token',
                    $data[
                        'session_token'
                    ]
                )

                ->where(
                    'is_active',
                    true
                )

                ->first();

        if (!$session) {

            return response()->json(
                [
                    'message' =>
                        'Session not found or expired.',
                ],
                404
            );
        }

        $session->update([
            'last_active_at' =>
                now(),
        ]);

        $participant =
            $session->participant;

        /*
         * Update most recently used participant
         * device IP information.
         */

        $this->touchLatestDeviceIp(

            $participant,

            $this->clientIp(
                $request
            )
        );

        return response()->json(
            $this->buildIdentityPayload(
                $participant,
                'session_token'
            )
        );
    }

    /**
     * Admin lookup by participant code.
     */
    public function lookupByCode(
        Request $request
    ): JsonResponse {

        $data =
            $request->validate([

                'event_id' => [
                    'required',
                    'exists:events,id'
                ],

                'code' => [
                    'required',
                    'string'
                ],
            ]);

        $event =
            Event::findOrFail(
                $data[
                    'event_id'
                ]
            );

        $participant =
            $this
                ->participantCodeService
                ->findByCode(

                    $event,

                    $data[
                        'code'
                    ]
                );

        if (!$participant) {

            return response()->json(
                [
                    'message' =>
                        'No participant found for that code.',
                ],
                404
            );
        }

        return response()->json(
            $this->buildAdminDetailPayload(
                $participant
            )
        );
    }

    /**
     * Admin participant detail.
     */
    public function adminShow(
        Participant $participant
    ): JsonResponse {

        return response()->json(
            $this->buildAdminDetailPayload(
                $participant
            )
        );
    }

    /**
     * Participant-facing prize status.
     */
    public function prizeStatus(
        Participant $participant
    ): JsonResponse {

        $progress =
            $this
                ->boothProgressService
                ->progress(
                    $participant
                );

        if (
            !$progress[
                'is_complete'
            ]
        ) {
            return response()->json([

                'participant_code' =>
                    $participant
                        ->participant_code,

                'progress' =>
                    $progress,

                'prize' =>
                    null,

                'prize_status' =>
                    null,
            ]);
        }

        $release =
            $this
                ->prizeReleaseService
                ->getOrCreate(
                    $participant
                );

        return response()->json([

            'participant_code' =>
                $participant
                    ->participant_code,

            'progress' =>
                $progress,

            'prize' =>
                $release
                    ->prize_name,

            'prize_status' =>
                $release
                    ->status,

            'released_at' =>
                $release
                    ->released_at,
        ]);
    }

    /**
     * Admin participants table.
     */
    public function adminIndex(
        Request $request
    ): JsonResponse {

        $query =
            Participant::with(
                'bingoCard.boothAssignments'
            );

        if (
            $request->has(
                'event_id'
            )
        ) {
            $query->where(
                'event_id',
                $request->query(
                    'event_id'
                )
            );
        }

        if (
            $request->filled(
                'event_day_id'
            )
        ) {
            $query->where(

                'registered_event_day_id',

                $request->query(
                    'event_day_id'
                )
            );
        }

        $participants =
            $query
                ->orderByDesc(
                    'created_at'
                )
                ->get()
                ->map(
                    function (
                        Participant $participant
                    ) {

                        $total =
                            $participant
                                ->bingoCard
                                ?->boothAssignments
                                ->count()
                            ??
                            0;

                        $completed =
                            $participant
                                ->bingoCard
                                ?->boothAssignments
                                ->where(
                                    'status',
                                    'completed'
                                )
                                ->count()
                            ??
                            0;

                        /*
                         * Participant can now have more
                         * than one browser alias.
                         *
                         * Show the most recently active one.
                         */

                        $device =
                            $this
                                ->latestDeviceFor(
                                    $participant
                                );

                        return [

                            'id' =>
                                $participant->id,

                            'participant_code' =>
                                $participant
                                    ->participant_code,

                            'created_at' =>
                                $participant
                                    ->created_at,

                            'registered_event_day_id' =>
                                $participant
                                    ->registered_event_day_id,

                            'completed' =>
                                $completed,

                            'total' =>
                                $total,

                            'device_id_short' =>
                                $device
                                    ?->short_display_id,

                            'first_ip_address' =>
                                $device
                                    ?->first_ip_address,

                            'last_ip_address' =>
                                $device
                                    ?->last_ip_address,
                        ];
                    }
                );

        return response()->json(
            $participants
        );
    }

    /**
     * Participant identity returned to frontend.
     */
    private function buildIdentityPayload(
        Participant $participant,
        ?string $matchType = null,
    ): array {

        $progress =
            $this
                ->boothProgressService
                ->progress(
                    $participant
                );

        $participant
            ->loadMissing(
                'session'
            );

        return [

            'participant_id' =>
                $participant->id,

            'participant_code' =>
                $participant
                    ->participant_code,

            'event_id' =>
                $participant
                    ->event_id,

            'session_token' =>
                $participant
                    ->session
                    ?->session_token,

            'device_status' =>
                'recognized',

            /*
             * Helpful when testing:
             *
             * new
             * device_id
             * fingerprint
             * session_token
             */

            'identity_match' =>
                $matchType,

            'progress' =>
                $progress,
        ];
    }

    /**
     * Admin participant detail payload.
     */
    private function buildAdminDetailPayload(
        Participant $participant
    ): array {

        $participant
            ->loadMissing(

                'bingoCard.boothAssignments.booth',

                'registeredEventDay',

                'prizeRelease'
            );

        $assignments =
            $participant
                ->bingoCard
                ?->boothAssignments
            ??
            collect();

        $progress =
            $this
                ->boothProgressService
                ->progress(
                    $participant
                );

        $release =
            $participant
                ->prizeRelease
            ??
            null;

        $device =
            $this->latestDeviceFor(
                $participant
            );

        $deviceHistory =
            $device
                ? $this
                    ->deviceIdentityService
                    ->historyFor(
                        $device
                    )
                : [
                    'participation_status' =>
                        null,

                    'previous_participation' =>
                        null,
                ];

        return [

            'participant' => [

                'id' =>
                    $participant->id,

                'participant_code' =>
                    $participant
                        ->participant_code,

                'event_day' =>
                    $participant
                        ->registeredEventDay

                        ? [
                            'day_number' =>
                                $participant
                                    ->registeredEventDay
                                    ->day_number,

                            'status' =>
                                $participant
                                    ->registeredEventDay
                                    ->status,
                        ]

                        : null,

                'device_status' =>
                    $device
                        ? 'recognized'
                        : 'unknown',

                'device_id' =>
                    $device
                        ?->display_id,

                'device_id_short' =>
                    $device
                        ?->short_display_id,

                'first_ip_address' =>
                    $device
                        ?->first_ip_address,

                'last_ip_address' =>
                    $device
                        ?->last_ip_address,
            ],

            'progress' =>
                $progress,

            'booths' =>
                $assignments
                    ->map(
                        fn ($assignment) => [

                            'booth_id' =>
                                $assignment
                                    ->booth_id,

                            'booth_name' =>
                                $assignment
                                    ->booth
                                    ?->booth_name,

                            'zone' =>
                                $assignment
                                    ->booth
                                    ?->zone,

                            'category' =>
                                $assignment
                                    ->booth
                                    ?->category,

                            'status' =>
                                $assignment
                                    ->status,

                            'completed_at' =>
                                $assignment
                                    ->completed_at,
                        ]
                    ),

            'device_history' =>
                $deviceHistory,

            'prize' =>
                $release

                    ? [
                        'name' =>
                            $release
                                ->prize_name,

                        'status' =>
                            $release
                                ->status,

                        'released_at' =>
                            $release
                                ->released_at,
                    ]

                    : null,

            'prize_release_locked_reason' =>
                $progress[
                    'is_complete'
                ]

                    ? null

                    : 'Participant has not completed all required booths.',
        ];
    }

    /**
     * Return most recently active browser/device
     * belonging to this participant.
     */
    private function latestDeviceFor(
        Participant $participant
    ): ?ParticipantDevice {

        return ParticipantDevice::query()

            ->where(
                'participant_id',
                $participant->id
            )

            ->orderByDesc(
                'last_seen_at'
            )

            ->orderByDesc(
                'id'
            )

            ->first();
    }

    /**
     * Update IP / last seen after session resume.
     */
    private function touchLatestDeviceIp(
        Participant $participant,
        ?string $ipAddress,
    ): void {

        $device =
            $this->latestDeviceFor(
                $participant
            );

        if (!$device) {
            return;
        }

        $updates = [
            'last_seen_at' =>
                now(),
        ];

        if ($ipAddress) {

            $updates[
                'last_ip_address'
            ] = $ipAddress;

            if (
                !$device
                    ->first_ip_address
            ) {
                $updates[
                    'first_ip_address'
                ] = $ipAddress;
            }
        }

        $device->update(
            $updates
        );
    }

    /**
     * IP is informational/admin data only.
     *
     * NEVER use IP as the unique participant ID.
     */
    private function clientIp(
        Request $request
    ): ?string {

        /*
         * Cloudflare forwarded IP.
         */

        $cloudflareIp =
            trim(
                (string)
                $request->header(
                    'CF-Connecting-IP'
                )
            );

        if (
            $cloudflareIp !== ''
            &&
            filter_var(
                $cloudflareIp,
                FILTER_VALIDATE_IP
            )
        ) {
            return $cloudflareIp;
        }

        /*
         * Normal Laravel/trusted-proxy IP.
         */

        $ip =
            $request->ip();

        return
            $ip
            &&
            filter_var(
                $ip,
                FILTER_VALIDATE_IP
            )

                ? $ip
                : null;
    }
}