<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\EventDay;
use App\Models\Evaluation;
use App\Models\GameSession;
use App\Models\Participant;
use App\Models\PrizeRelease;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminController extends Controller
{
    /**
     * Resolve the event used by the dashboard.
     *
     * If event_id was explicitly supplied, use it.
     *
     * Otherwise use the currently ACTIVE event.
     */
    private function resolveEventId(
        ?int $requestedEventId
    ): int {
        if ($requestedEventId) {
            return $requestedEventId;
        }

        $activeEventId =
            Event::query()
                ->where(
                    'status',
                    'active'
                )
                ->value('id');

        if ($activeEventId) {
            return (int) $activeEventId;
        }

        $firstEventId =
            Event::query()
                ->orderBy('id')
                ->value('id');

        return (int) (
            $firstEventId
            ?? 1
        );
    }


    /**
     * Admin Dashboard.
     */
    public function dashboard(
        Request $request
    ): JsonResponse {
        /*
        |--------------------------------------------------------------------------
        | Resolve Event
        |--------------------------------------------------------------------------
        */

        $requestedEventId =
            $request->filled('event_id')
                ? (int) $request->query(
                    'event_id'
                )
                : null;

        $eventId =
            $this->resolveEventId(
                $requestedEventId
            );

        $event =
            Event::findOrFail(
                $eventId
            );


        /*
        |--------------------------------------------------------------------------
        | Resolve Event Day
        |--------------------------------------------------------------------------
        */

        $eventDay = null;

        if (
            $request->filled(
                'event_day_id'
            )
        ) {
            $eventDay =
                EventDay::query()
                    ->where(
                        'event_id',
                        $eventId
                    )
                    ->where(
                        'id',
                        (int)
                        $request->query(
                            'event_day_id'
                        )
                    )
                    ->first();
        } elseif (
            $request->filled('day')
            &&
            $request->query('day')
                !== 'all'
        ) {
            $eventDay =
                EventDay::query()
                    ->where(
                        'event_id',
                        $eventId
                    )
                    ->where(
                        'day_number',
                        (int)
                        $request->query(
                            'day'
                        )
                    )
                    ->first();
        }


        /*
        |--------------------------------------------------------------------------
        | Participants
        |--------------------------------------------------------------------------
        */

        $participantsQuery =
            Participant::query()
                ->where(
                    'event_id',
                    $eventId
                );

        /*
         * Only apply a Day filter when
         * an actual EventDay was found.
         */
        if ($eventDay) {
            $participantsQuery
                ->where(
                    'registered_event_day_id',
                    $eventDay->id
                );
        }

        $totalParticipants =
            (clone $participantsQuery)
                ->where(
                    function ($query) {
                        $query
                            ->where(
                                function ($digital) {
                                    $digital
                                        ->where('is_plan_b', false)
                                        ->whereDoesntHave('manualCard');
                                }
                            )
                            ->orWhereHas('evaluation');
                    }
                )
                ->distinct('participants.id')
                ->count();


        /*
        |--------------------------------------------------------------------------
        | Total Completed Booth Visits
        |--------------------------------------------------------------------------
        |
        | A booth visit is a bingo_card_booths row where:
        |
        | status = completed
        |
        */

        $boothVisitsQuery =
            DB::table(
                'bingo_card_booths'
            )
                ->join(
                    'bingo_cards',
                    'bingo_cards.id',
                    '=',
                    'bingo_card_booths.bingo_card_id'
                )
                ->join(
                    'participants',
                    'participants.id',
                    '=',
                    'bingo_cards.participant_id'
                )
                ->where(
                    'participants.event_id',
                    $eventId
                )
                ->where(
                    'bingo_card_booths.status',
                    'completed'
                );

        /*
         * For All Days, do NOT filter by event_day_id.
         *
         * This is important because older scans may
         * have event_day_id = NULL.
         */
        if ($eventDay) {
            $boothVisitsQuery
                ->where(
                    'bingo_card_booths.event_day_id',
                    $eventDay->id
                );
        }

        $totalBoothVisits =
            (clone $boothVisitsQuery)
                ->count();


        /*
        |--------------------------------------------------------------------------
        | Visitors Per Booth
        |--------------------------------------------------------------------------
        |
        | We start from BOOTHS so even booths with 0 visits
        | still appear on the dashboard.
        */

        $boothVisitorsQuery =
            DB::table('booths')
                ->leftJoin(
                    'bingo_card_booths',
                    function ($join) use (
                        $eventDay
                    ) {
                        $join->on(
                            'bingo_card_booths.booth_id',
                            '=',
                            'booths.id'
                        );

                        $join->where(
                            'bingo_card_booths.status',
                            '=',
                            'completed'
                        );

                        /*
                         * Only filter by day if the
                         * admin selected an actual day.
                         */
                        if ($eventDay) {
                            $join->where(
                                'bingo_card_booths.event_day_id',
                                '=',
                                $eventDay->id
                            );
                        }
                    }
                )
                ->leftJoin(
                    'bingo_cards',
                    'bingo_cards.id',
                    '=',
                    'bingo_card_booths.bingo_card_id'
                )
                ->leftJoin(
                    'participants',
                    'participants.id',
                    '=',
                    'bingo_cards.participant_id'
                )
                ->where(
                    'booths.event_id',
                    $eventId
                )
                ->where('booths.status', 'active')
                ->whereNull('booths.deleted_at')
                ->select([
                    'booths.id',
                    'booths.booth_name',
                    'booths.category',
                    'booths.zone',

                    DB::raw(
                        "
                        COUNT(
                            DISTINCT CASE
                                WHEN participants.event_id = {$eventId}
                                THEN participants.id
                                ELSE NULL
                            END
                        ) AS visitor_count
                        "
                    ),
                ])
                ->groupBy(
                    'booths.id',
                    'booths.booth_name',
                    'booths.category',
                    'booths.zone'
                )
                ->orderBy('booths.id');

        $visitorPage = max((int) $request->query('visitor_page', 1), 1);
        $visitorPerPage = min(max((int) $request->query('visitor_per_page', 10), 1), 100);
        $boothVisitorsPaginator = $boothVisitorsQuery->paginate(
            $visitorPerPage,
            ['*'],
            'visitor_page',
            $visitorPage
        );


        $boothVisitors =
            $boothVisitorsPaginator->getCollection()
                ->map(
                    function ($row) {
                        return [
                            'booth_id' =>
                                (int) $row->id,

                            'booth_name' =>
                                $row->booth_name
                                ?? 'Exhibitor Booth',

                            'category' =>
                                $row->category
                                ?? '',

                            'zone' =>
                                $row->zone
                                ?? 'No Zone',

                            'visitors' =>
                                (int)
                                $row->visitor_count,
                        ];
                    }
                )
                ->values();


        /*
        |--------------------------------------------------------------------------
        | Completed Passports
        |--------------------------------------------------------------------------
        */

        $completedPassports =
            Participant::query()
                ->where(
                    'event_id',
                    $eventId
                )
                ->when(
                    $eventDay,
                    function ($query) use (
                        $eventDay
                    ) {
                        $query->where(
                            'registered_event_day_id',
                            $eventDay->id
                        );
                    }
                )
                ->whereHas(
                    'bingoCard'
                )
                ->get()
                ->filter(
                    function (
                        Participant $participant
                    ) {
                        $card =
                            $participant
                                ->bingoCard()
                                ->with(
                                    'boothAssignments'
                                )
                                ->first();

                        if (!$card) {
                            return false;
                        }

                        $total =
                            $card
                                ->boothAssignments
                                ->count();

                        $completed =
                            $card
                                ->boothAssignments
                                ->where(
                                    'status',
                                    'completed'
                                )
                                ->count();

                        return
                            $total > 0
                            &&
                            $completed >= $total;
                    }
                )
                ->count();


        /*
        |--------------------------------------------------------------------------
        | Prize Statistics
        |--------------------------------------------------------------------------
        */

        $prizeQuery =
            PrizeRelease::query()
                ->where(
                    'event_id',
                    $eventId
                );

        if ($eventDay) {
            $prizeQuery
                ->where(
                    'event_day_id',
                    $eventDay->id
                );
        }

        $prizesReleased =
            (clone $prizeQuery)
                ->where(
                    'status',
                    PrizeRelease::STATUS_RELEASED
                )
                ->count();

        $prizesPending =
            (clone $prizeQuery)
                ->where(
                    'status',
                    PrizeRelease::STATUS_NOT_RELEASED
                )
                ->count();


        /*
        |--------------------------------------------------------------------------
        | Local Evaluation + Spin Integration
        |--------------------------------------------------------------------------
        */

        $evaluationsCount =
            Evaluation::query()
                ->whereHas(
                    'participant',
                    function ($query) use ($eventId, $eventDay) {
                        $query->where('event_id', $eventId);
                        if ($eventDay) {
                            $query->where('registered_event_day_id', $eventDay->id);
                        }
                    }
                )
                ->count();

        $spinsCount =
            GameSession::query()
                ->whereHas(
                    'participant',
                    function ($query) use ($eventId, $eventDay) {
                        $query->where('event_id', $eventId);
                        if ($eventDay) {
                            $query->where('registered_event_day_id', $eventDay->id);
                        }
                    }
                )
                ->where('wheel_spun', true)
                ->count();

        $gameStatus = [
            'connected' => true,
            'message' => 'Local Spin the Wheel module is connected.',
            'spins_count' => $spinsCount,
        ];

        $evalStatus = [
            'connected' => true,
            'message' => 'Local Evaluation module is connected.',
            'count' => $evaluationsCount,
        ];


        /*
        |--------------------------------------------------------------------------
        | Debug Information
        |--------------------------------------------------------------------------
        |
        | I am including this temporarily so we can immediately
        | see whether the participant and dashboard are using the
        | same event.
        */

        $allParticipantEventCounts =
            Participant::query()
                ->select(
                    'event_id',
                    DB::raw(
                        'COUNT(*) AS participant_count'
                    )
                )
                ->groupBy(
                    'event_id'
                )
                ->pluck(
                    'participant_count',
                    'event_id'
                );


        /*
        |--------------------------------------------------------------------------
        | Response
        |--------------------------------------------------------------------------
        */

        return response()->json([
            'recent_booth_scans' => \App\Models\BingoCardBooth::query()
                ->with(['bingoCard.participant', 'scannedBooth', 'booth'])
                ->where('status', 'completed')->whereNotNull('completed_at')->whereNull('completion_source')
                ->whereHas('bingoCard.participant', fn ($query) => $query
                    ->where('event_id', $eventId)->where('is_plan_b', false)
                    ->whereDoesntHave('manualCard'))
                ->when($eventDay, fn ($query) => $query->where('event_day_id', $eventDay->id))
                ->orderByDesc('completed_at')->orderByDesc('id')->limit(20)->get()
                ->map(fn ($scan) => [
                    'id' => $scan->id,
                    'participant_code' => $scan->bingoCard->participant->participant_code,
                    'booth_name' => ($scan->scannedBooth ?? $scan->booth)?->booth_name ?? 'Archived booth',
                    'scanned_at' => $scan->completed_at->toIso8601String(),
                ]),
            'central_tendency' => app(\App\Services\DashboardStatistics::class)->forEvent($eventId, $eventDay?->id),
            'event_id' =>
                $eventId,

            'event_name' =>
                $event->name,

            'event_day' =>
                $eventDay
                    ? [
                        'id' =>
                            $eventDay->id,

                        'day_number' =>
                            $eventDay->day_number,

                        'status' =>
                            $eventDay->status,
                    ]
                    : null,

            'total_participants' =>
                $totalParticipants,

            'completed_passports' =>
                $completedPassports,

            'booth_visits' =>
                $totalBoothVisits,

            'booth_visitors' =>
                $boothVisitors,

            'booth_visitors_pagination' => [
                'current_page' => $boothVisitorsPaginator->currentPage(),
                'last_page' => $boothVisitorsPaginator->lastPage(),
                'per_page' => $boothVisitorsPaginator->perPage(),
                'total' => $boothVisitorsPaginator->total(),
            ],

            'prizes_released' =>
                $prizesReleased,

            'prizes_pending' =>
                $prizesPending,

            'game_integration' =>
                $gameStatus,

            'evaluation_integration' =>
                $evalStatus,

            'evaluations_count' =>
                $evaluationsCount,

            'spins_count' =>
                $spinsCount,

            /*
             * Temporary debug.
             */
            'debug' => [
                'dashboard_event_id' =>
                    $eventId,

                'participants_per_event' =>
                    $allParticipantEventCounts,
            ],
        ]);
    }
}
