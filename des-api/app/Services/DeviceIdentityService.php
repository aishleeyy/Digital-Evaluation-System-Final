<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Participant;
use App\Models\ParticipantDevice;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class DeviceIdentityService
{
    public function hash(string $rawValue): string
    {
        return hash(
            'sha256',
            trim($rawValue)
        );
    }

    /**
     * Resolve participant identity.
     *
     * Priority:
     *
     * 1. Exact browser/device ID
     * 2. Cross-browser fingerprint
     * 3. New participant
     *
     * IMPORTANT:
     * hardware_id is only a best-effort browser/device
     * fingerprint. It is NOT a MAC address or IMEI.
     */
    public function findOrRegisterParticipant(
        Event $event,
        string $rawDeviceId,
        ?string $rawHardwareId,
        array $participantAttributes = [],
        ?string $ipAddress = null,
    ): array {

        $deviceHash =
            $this->hash(
                $rawDeviceId
            );

        $hardwareHash =
            $rawHardwareId
                ? $this->hash(
                    $rawHardwareId
                )
                : null;


        /*
        |--------------------------------------------------------------------------
        | 1. EXACT BROWSER ID
        |--------------------------------------------------------------------------
        |
        | This is our strongest browser-side identity.
        |
        | If this browser is already known, always return
        | the SAME participant.
        |
        */

        $exactDevice =
            ParticipantDevice::query()

                ->where(
                    'event_id',
                    $event->id
                )

                ->where(
                    'device_identifier_hash',
                    $deviceHash
                )

                ->with(
                    'participant'
                )

                ->first();


        if (
            $exactDevice
            &&
            $exactDevice->participant
        ) {

            /*
             * IMPORTANT FIX:
             *
             * The browser may have been registered using
             * an older fingerprint algorithm.
             *
             * Since the exact device UUID already proves
             * this browser belongs to this participant,
             * we are allowed to refresh its fingerprint.
             *
             * This lets the SECOND browser find this same
             * participant using the newer fingerprint.
             */

            $this->touchDevice(
                $exactDevice,
                $hardwareHash,
                $ipAddress,
                true
            );


            return [

                'status' =>
                    'existing',

                'participant' =>
                    $exactDevice
                        ->participant,

                'is_returning' =>
                    true,

                'match_type' =>
                    'device_id',
            ];
        }


        /*
        |--------------------------------------------------------------------------
        | 2. FINGERPRINT MATCH
        |--------------------------------------------------------------------------
        */

        if (
            $hardwareHash
        ) {

            $fingerprintResult =
                $this->findByFingerprint(

                    $event,

                    $hardwareHash,

                    $deviceHash,

                    $ipAddress
                );


            if (
                $fingerprintResult
                !==
                null
            ) {

                return
                    $fingerprintResult;
            }
        }


        /*
        |--------------------------------------------------------------------------
        | 3. NEW PARTICIPANT
        |--------------------------------------------------------------------------
        */

        try {

            return DB::transaction(

                function () use (

                    $event,

                    $deviceHash,

                    $hardwareHash,

                    $participantAttributes,

                    $ipAddress

                ) {

                    /*
                     * Check exact ID again inside
                     * transaction.
                     */

                    $existing =
                        ParticipantDevice::query()

                            ->where(
                                'event_id',
                                $event->id
                            )

                            ->where(
                                'device_identifier_hash',
                                $deviceHash
                            )

                            ->with(
                                'participant'
                            )

                            ->first();


                    if (
                        $existing
                        &&
                        $existing->participant
                    ) {

                        $this->touchDevice(

                            $existing,

                            $hardwareHash,

                            $ipAddress,

                            true
                        );


                        return [

                            'status' =>
                                'existing',

                            'participant' =>
                                $existing
                                    ->participant,

                            'is_returning' =>
                                true,

                            'match_type' =>
                                'device_id',
                        ];
                    }


                    /*
                     * Check fingerprint again.
                     */

                    if (
                        $hardwareHash
                    ) {

                        $fingerprintResult =
                            $this->findByFingerprint(

                                $event,

                                $hardwareHash,

                                $deviceHash,

                                $ipAddress
                            );


                        if (
                            $fingerprintResult
                            !==
                            null
                        ) {

                            return
                                $fingerprintResult;
                        }
                    }


                    /*
                     * Nothing matched.
                     *
                     * Only now create a participant.
                     */

                    $participant =
                        Participant::create(

                            array_merge(

                                $participantAttributes,

                                [

                                    'event_id' =>
                                        $event->id,
                                ]
                            )
                        );


                    ParticipantDevice::create([

                        'event_id' =>
                            $event->id,

                        'participant_id' =>
                            $participant->id,

                        'device_identifier_hash' =>
                            $deviceHash,

                        'hardware_identifier_hash' =>
                            $hardwareHash,

                        'first_ip_address' =>
                            $ipAddress,

                        'last_ip_address' =>
                            $ipAddress,

                        'first_seen_at' =>
                            now(),

                        'last_seen_at' =>
                            now(),
                    ]);


                    return [

                        'status' =>
                            'new',

                        'participant' =>
                            $participant,

                        'is_returning' =>
                            false,

                        'match_type' =>
                            'new',
                    ];
                }
            );

        } catch (
            QueryException $exception
        ) {

            /*
             * Another request may have created
             * the device row first.
             */

            $winner =
                ParticipantDevice::query()

                    ->where(
                        'event_id',
                        $event->id
                    )

                    ->where(
                        'device_identifier_hash',
                        $deviceHash
                    )

                    ->with(
                        'participant'
                    )

                    ->first();


            if (
                $winner
                &&
                $winner->participant
            ) {

                $this->touchDevice(

                    $winner,

                    $hardwareHash,

                    $ipAddress,

                    true
                );


                return [

                    'status' =>
                        'existing',

                    'participant' =>
                        $winner
                            ->participant,

                    'is_returning' =>
                        true,

                    'match_type' =>
                        'device_id',
                ];
            }


            throw $exception;
        }
    }


    /**
     * Cross-browser fingerprint lookup.
     */
    private function findByFingerprint(
        Event $event,
        string $hardwareHash,
        string $deviceHash,
        ?string $ipAddress,
    ): ?array {


        $matches =
            ParticipantDevice::query()

                ->where(
                    'event_id',
                    $event->id
                )

                ->where(
                    'hardware_identifier_hash',
                    $hardwareHash
                )

                ->with(
                    'participant'
                )

                ->get();


        /*
         * Fingerprint never seen.
         */

        if (
            $matches->isEmpty()
        ) {

            return null;
        }


        /*
         * Get UNIQUE participant IDs.
         *
         * Multiple browser rows for the SAME
         * participant are perfectly okay.
         */

        $participantIds =
            $matches

                ->pluck(
                    'participant_id'
                )

                ->filter()

                ->unique()

                ->values();


        /*
         * Same fingerprint belongs to more than
         * one participant.
         *
         * Unsafe to guess.
         *
         * DO NOT create another participant.
         */
        if (
            $participantIds->count()
            >
            1
        ) {

            return [

                'status' =>
                    'ambiguous',

                'participant' =>
                    null,

                'is_returning' =>
                    false,

                'match_type' =>
                    'fingerprint_ambiguous',
            ];
        }


        $participantId =
            (int)
            $participantIds
                ->first();


        $participant =
            Participant::find(
                $participantId
            );


        if (
            !$participant
        ) {

            return null;
        }


        /*
        |--------------------------------------------------------------------------
        | ATTACH THE NEW BROWSER
        |--------------------------------------------------------------------------
        |
        | Example:
        |
        | Safari:
        | device hash AAA
        |
        | Chrome:
        | device hash BBB
        |
        | Both rows will point to participant 7.
        |
        */


        $browserAlias =
            ParticipantDevice::query()

                ->where(
                    'event_id',
                    $event->id
                )

                ->where(
                    'device_identifier_hash',
                    $deviceHash
                )

                ->first();


        if (
            $browserAlias
        ) {

            /*
             * Never silently steal a browser
             * already attached to somebody else.
             */

            if (
                (int)
                $browserAlias
                    ->participant_id

                !==

                $participantId
            ) {

                return [

                    'status' =>
                        'ambiguous',

                    'participant' =>
                        null,

                    'is_returning' =>
                        false,

                    'match_type' =>
                        'device_conflict',
                ];
            }


            $this->touchDevice(

                $browserAlias,

                $hardwareHash,

                $ipAddress,

                true
            );

        } else {

            ParticipantDevice::create([

                'event_id' =>
                    $event->id,

                'participant_id' =>
                    $participantId,

                'device_identifier_hash' =>
                    $deviceHash,

                'hardware_identifier_hash' =>
                    $hardwareHash,

                'first_ip_address' =>
                    $ipAddress,

                'last_ip_address' =>
                    $ipAddress,

                'first_seen_at' =>
                    now(),

                'last_seen_at' =>
                    now(),
            ]);
        }


        /*
         * Touch all fingerprint aliases that
         * already belong to the same participant.
         */

        foreach (
            $matches as $match
        ) {

            if (
                (int)
                $match->participant_id
                ===
                $participantId
            ) {

                $this->touchDevice(

                    $match,

                    $hardwareHash,

                    $ipAddress,

                    false
                );
            }
        }


        return [

            'status' =>
                'existing',

            'participant' =>
                $participant,

            'is_returning' =>
                true,

            'match_type' =>
                'fingerprint',
        ];
    }


    /**
     * Update a participant device.
     *
     * $replaceFingerprint = true only when we already
     * have a strong identity match such as the exact
     * browser device UUID.
     */
    private function touchDevice(
        ParticipantDevice $device,
        ?string $hardwareHash,
        ?string $ipAddress,
        bool $replaceFingerprint = false,
    ): void {


        $updates = [

            'last_seen_at' =>
                now(),
        ];


        /*
        |--------------------------------------------------------------------------
        | FINGERPRINT
        |--------------------------------------------------------------------------
        */

        if (
            $hardwareHash
        ) {

            if (
                !$device
                    ->hardware_identifier_hash
            ) {

                /*
                 * Old record had no fingerprint.
                 */

                $updates[
                    'hardware_identifier_hash'
                ] =
                    $hardwareHash;

            } elseif (
                $replaceFingerprint
                &&
                $device
                    ->hardware_identifier_hash
                !==
                $hardwareHash
            ) {

                /*
                 * Upgrade old fingerprint algorithm
                 * to the current one.
                 *
                 * Safe here because the exact browser
                 * UUID already matched.
                 */

                $updates[
                    'hardware_identifier_hash'
                ] =
                    $hardwareHash;
            }
        }


        /*
        |--------------------------------------------------------------------------
        | IP ADDRESS
        |--------------------------------------------------------------------------
        |
        | Information only.
        |
        | NEVER identity.
        |
        */

        if (
            $ipAddress
        ) {

            $updates[
                'last_ip_address'
            ] =
                $ipAddress;


            if (
                !$device
                    ->first_ip_address
            ) {

                $updates[
                    'first_ip_address'
                ] =
                    $ipAddress;
            }
        }


        $device->update(
            $updates
        );
    }


    /**
     * Admin previous-participation information.
     */
    public function historyFor(
        ParticipantDevice $device
    ): array {


        $query =
            ParticipantDevice::query()

                /*
                 * Ignore browser aliases belonging
                 * to the same participant.
                 */

                ->where(
                    'participant_id',
                    '!=',
                    $device
                        ->participant_id
                )

                ->where(

                    function (
                        $query
                    ) use (
                        $device
                    ) {

                        $query->where(

                            'device_identifier_hash',

                            $device
                                ->device_identifier_hash
                        );


                        if (
                            $device
                                ->hardware_identifier_hash
                        ) {

                            $query->orWhere(

                                'hardware_identifier_hash',

                                $device
                                    ->hardware_identifier_hash
                            );
                        }
                    }
                )

                ->with([

                    'participant.bingoCard.boothAssignments',

                    'participant.event',
                ])

                ->orderByDesc(
                    'first_seen_at'
                );


        $other =
            $query->first();


        if (
            !$other
            ||
            !$other->participant
        ) {

            return [

                'participation_status' =>
                    'first',

                'previous_participation' =>
                    null,
            ];
        }


        $previousParticipant =
            $other
                ->participant;


        $card =
            $previousParticipant
                ->bingoCard;


        $total =
            $card
                ?->boothAssignments
                ->count()
            ??
            0;


        $completed =
            $card
                ?->boothAssignments
                ->where(
                    'status',
                    'completed'
                )
                ->count()
            ??
            0;


        $isComplete =
            $total
            >
            0

            &&

            $completed
            >=
            $total;


        return [

            'participation_status' =>

                $isComplete

                    ? 'completed_previously'

                    : 'returning',


            'previous_participation' => [

                'participant_code' =>
                    $previousParticipant
                        ->participant_code,

                'event_name' =>
                    $previousParticipant
                        ->event
                        ?->name,

                'completed_booths' =>
                    $completed,

                'required_booths' =>
                    $total,

                'completed' =>
                    $isComplete,

                'registered_at' =>
                    $previousParticipant
                        ->created_at,
            ],
        ];
    }
}