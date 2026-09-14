<?php

namespace App\Services;

use App\Models\BingoCard;
use App\Models\Booth;
use App\Models\Event;
use App\Models\Participant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class BoothAssignmentService
{
    /**
     * Create one Bingo Card for a participant.
     */
    public function assignForParticipant(
        Participant $participant
    ): BingoCard {
        return $this->generateCard($participant);
    }

    /**
     * Generate the participant's Bingo card.
     *
     * Standard 10-card arrangement:
     *
     * #1  Regular
     * #2  Wildcard
     * #3  Regular
     * #4  Regular
     * #5  Wildcard
     * #6  Regular
     * #7  Regular
     * #8  Wildcard
     * #9  Regular
     * #10 Regular
     *
     * Wildcards therefore do not sit beside each other.
     */
    public function generateCard(
        Participant $participant
    ): BingoCard {
        return DB::transaction(
            function () use ($participant) {

                // Serialize generation per participant so duplicate requests reuse one card.
                Participant::whereKey($participant->id)->lockForUpdate()->firstOrFail();
                $existing = $participant->bingoCard()->first();
                if ($existing) return $existing;

                $bingoCard = BingoCard::create([
                    'participant_id' =>
                        $participant->id,
                ]);

                $selectedBooths =
                    $this->resolveRequiredBooths(
                        $participant->event
                    );

                $now = now();
                $rows = $selectedBooths->map(fn ($booth) => [
                    'bingo_card_id' => $bingoCard->id,
                    'booth_id' => $booth->id,
                    'status' => 'assigned',
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->all();
                if ($rows) DB::table('bingo_card_booths')->insert($rows);

                return $bingoCard;
            }
        );
    }

    /**
     * Resolve all booths required by the event
     * then arrange wildcard booths apart.
     */
    public function resolveRequiredBooths(
        Event $event
    ): Collection {

        $counts = $this->assignmentCountsForEvent($event);
        $selected =
            $event->isFlexibleSelectionMode()
                ? $this->pickFlexibleSelection($event)
                : $this->pickConfiguredQuotas($event, $counts);

        $selected = $this->normalizeWildcardSelection($selected, $event, $counts);

        if ((bool) ($event->centerpiece_always_included ?? true)) {
            $centerpieceQuery = Booth::query()
                ->where('event_id', $event->id)
                ->where('status', 'active')
                ->where('category', Booth::CATEGORY_CENTERPIECE);

            $centerpiece = (clone $centerpieceQuery)
                ->whereRaw('LOWER(TRIM(booth_name)) = ?', [
                    'teki interactive centerpiece',
                ])
                ->first()
                ?? $centerpieceQuery->orderBy('id')->first();

            if ($centerpiece && !$selected->contains('id', $centerpiece->id)) {
                $existingCenterpieceIndex = $selected->search(
                    fn (Booth $booth) => $booth->category === Booth::CATEGORY_CENTERPIECE
                );

                if ($existingCenterpieceIndex !== false) {
                    $selected->put($existingCenterpieceIndex, $centerpiece);
                    $selected = $selected->values();
                } else {
                    $selected = $selected->prepend($centerpiece)->values();
                }
            }
        }

        return $this->spreadWildcards(
            $selected
        );
    }

    /**
     * Only the four configured event Wild Cards (1-4) may appear on cards.
     * This guard applies to both booth-selection modes.
     */
    private function normalizeWildcardSelection(
        Collection $selected,
        Event $event,
        Collection $counts
    ): Collection {
        $regular = $selected
            ->reject(fn (Booth $booth) => $booth->category === Booth::CATEGORY_WILDCARD)
            ->values();

        $requestedWildcardCount = min(
            4,
            $selected
                ->filter(fn (Booth $booth) => $booth->category === Booth::CATEGORY_WILDCARD)
                ->count()
        );

        if ($requestedWildcardCount === 0) {
            return $regular;
        }

        $wildcardPool = Booth::query()
            ->where('event_id', $event->id)
            ->where('status', 'active')
            ->where('category', Booth::CATEGORY_WILDCARD)
            ->get()
            ->filter(
                fn (Booth $booth) => preg_match(
                    '/\b([1-4])\s*$/',
                    trim((string) $booth->booth_name)
                ) === 1
            )
            ->values();

        $wildcards = $this
            ->balanced(
                $wildcardPool,
                $counts
            )
            ->take($requestedWildcardCount)
            ->values();

        return $regular->concat($wildcards)->values();
    }

    /**
     * Flexible mode:
     * use exactly the booths selected by admin.
     */
    private function pickFlexibleSelection(
        Event $event
    ): Collection {

        return $event
            ->requiredBooths()
            ->where(
                'booths.status',
                'active'
            )
            ->get()
            ->values();
    }

    /**
     * Fixed mode:
     *
     * Follow event category quotas while
     * balancing traffic between booths.
     */
    private function pickConfiguredQuotas(
        Event $event,
        Collection $counts
    ): Collection {

        $target =
            max(
                1,
                (int)
                (
                    $event->total_required_booths
                    ??
                    10
                )
            );

        $activeBooths =
            Booth::query()

                ->where(
                    'event_id',
                    $event->id
                )

                ->where(
                    'status',
                    'active'
                )

                ->get();

        if ($activeBooths->isEmpty()) {
            return collect();
        }


        /*
        |--------------------------------------------------------------------------
        | Wildcard pool
        |--------------------------------------------------------------------------
        |
        | category = wildcard represents the
        | not-yet-confirmed participating exhibits.
        |
        */

        $wildcardPool =
            $activeBooths

                ->where(
                    'category',
                    Booth::CATEGORY_WILDCARD
                )

                ->filter(
                    fn (Booth $booth) =>
                        preg_match(
                            '/\b([1-4])\s*$/',
                            trim((string) $booth->booth_name)
                        ) === 1
                )

                ->sortBy(
                    function (Booth $booth): int {
                        preg_match(
                            '/\b([1-4])\s*$/',
                            trim((string) $booth->booth_name),
                            $matches
                        );

                        return (int) ($matches[1] ?? 99);
                    }
                )

                ->values();

        $wildcardRequested =
            max(
                0,
                (int)
                (
                    $event->quota_wildcard
                    ??
                    3
                )
            );

        $wildcardTarget =
            min(
                $wildcardRequested,
                4,
                $wildcardPool->count(),
                $target
            );

        /*
         * Reserve room for Wild Cards first.
         */
        $regularTarget =
            max(
                0,
                $target - $wildcardTarget
            );

        $regular =
            collect();

        /*
        |--------------------------------------------------------------------------
        | Centerpiece
        |--------------------------------------------------------------------------
        */

        $centerpieceRequested =
            max(
                0,
                (int)
                (
                    $event->quota_centerpiece
                    ??
                    1
                )
            );

        if (
            (bool)
            (
                $event->centerpiece_always_included
                ??
                true
            )
        ) {
            $centerpieceRequested =
                max(
                    1,
                    $centerpieceRequested
                );
        }

        $this->appendBalancedCategory(
            $regular,
            $activeBooths,
            Booth::CATEGORY_CENTERPIECE,
            min(
                $centerpieceRequested,
                $regularTarget
                    -
                $regular->count()
            ),
            $counts
        );

        /*
        |--------------------------------------------------------------------------
        | Big Four
        |--------------------------------------------------------------------------
        */

        $this->appendBalancedCategory(
            $regular,
            $activeBooths,
            Booth::CATEGORY_BIG_FOUR,
            min(
                max(
                    0,
                    (int)
                    (
                        $event->quota_big_four
                        ??
                        3
                    )
                ),
                $regularTarget
                    -
                $regular->count()
            ),
            $counts
        );

        /*
        |--------------------------------------------------------------------------
        | Confirmed
        |--------------------------------------------------------------------------
        */

        $this->appendBalancedCategory(
            $regular,
            $activeBooths,
            Booth::CATEGORY_CONFIRMED,
            min(
                max(
                    0,
                    (int)
                    (
                        $event->quota_confirmed
                        ??
                        3
                    )
                ),
                $regularTarget
                    -
                $regular->count()
            ),
            $counts
        );

        /*
        |--------------------------------------------------------------------------
        | Fill missing regular positions
        |--------------------------------------------------------------------------
        */

        if (
            $regular->count()
            <
            $regularTarget
        ) {

            $needed =
                $regularTarget
                -
                $regular->count();

            $alreadySelected =
                $regular
                    ->pluck('id')
                    ->all();

            $fallbackRegular =
                $activeBooths

                    ->reject(
                        fn (Booth $booth) =>
                            $booth->category
                            ===
                            Booth::CATEGORY_WILDCARD
                    )

                    ->reject(
                        fn (Booth $booth) =>
                            in_array(
                                $booth->id,
                                $alreadySelected,
                                true
                            )
                    );

            $regular =
                $regular->concat(
                    $this
                        ->balanced(
                            $fallbackRegular,
                            $counts
                        )
                        ->take($needed)
                );
        }

        /*
        |--------------------------------------------------------------------------
        | Choose wildcard exhibits
        |--------------------------------------------------------------------------
        */

        $wildcards =
            $this
                ->balanced(
                    $wildcardPool,
                    $counts
                )

                ->take(
                    $wildcardTarget
                )

                ->values();

        $selected =
            $regular

                ->concat(
                    $wildcards
                )

                ->take(
                    $target
                )

                ->values();

        /*
        |--------------------------------------------------------------------------
        | Last fallback
        |--------------------------------------------------------------------------
        */

        if (
            $selected->count()
            <
            $target
        ) {

            $needed =
                $target
                -
                $selected->count();

            $selectedIds =
                $selected
                    ->pluck('id')
                    ->all();

            $fallback =
                $activeBooths
                    ->reject(
                        fn (Booth $booth) =>
                            in_array(
                                $booth->id,
                                $selectedIds,
                                true
                            )
                    );

            $selected =
                $selected->concat(
                    $this
                        ->balanced(
                            $fallback,
                            $counts
                        )
                        ->take($needed)
                );
        }

        return $selected->values();
    }

    /**
     * Add one category while still favoring
     * less-used booths.
     */
    private function appendBalancedCategory(
        Collection &$selected,
        Collection $activeBooths,
        string $category,
        int $count,
        Collection $assignmentCounts
    ): void {

        if ($count <= 0) {
            return;
        }

        $alreadySelected =
            $selected
                ->pluck('id')
                ->all();

        $pool =
            $activeBooths

                ->where(
                    'category',
                    $category
                )

                ->reject(
                    fn (Booth $booth) =>
                        in_array(
                            $booth->id,
                            $alreadySelected,
                            true
                        )
                );

        $selected =
            $selected
                ->concat(
                    $this
                        ->balanced(
                            $pool,
                            $assignmentCounts
                        )
                        ->take($count)
                )
                ->values();
    }

    /**
     * Booths with fewer previous assignments
     * are placed first.
     */
    private function balanced(
        Collection $booths,
        Collection $assignmentCounts
    ): Collection {

        return $booths

            ->map(
                function (
                    Booth $booth
                ) use (
                    $assignmentCounts
                ) {

                    $booth
                        ->balanced_assignment_count =
                            (int)
                            (
                                $assignmentCounts[
                                    $booth->id
                                ]
                                ??
                                0
                            );

                    return $booth;
                }
            )

            ->groupBy(
                fn (Booth $booth) =>
                    $booth
                        ->balanced_assignment_count
            )

            ->sortKeys()

            ->flatMap(
                fn (Collection $group) =>
                    $group->shuffle()
            )

            ->values();
    }

    /**
     * Number of times each booth has already
     * appeared on Bingo cards for this event.
     */
    private function assignmentCountsForEvent(
        Event $event
    ): Collection {

        return DB::table(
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
                $event->id
            )

            ->select(
                'bingo_card_booths.booth_id',
                DB::raw(
                    'COUNT(*) AS assignment_count'
                )
            )

            ->groupBy(
                'bingo_card_booths.booth_id'
            )

            ->pluck(
                'assignment_count',
                'booth_id'
            );
    }

    /**
     * Spread Wild Cards apart.
     *
     * Standard case:
     *
     * 7 regular + 3 wildcard
     *
     * R W R R W R R W R R
     *
     * Wildcard positions:
     * 2, 5, 8
     */
    private function spreadWildcards(
        Collection $booths
    ): Collection {

        $regular =
            $booths

                ->reject(
                    fn (Booth $booth) =>
                        $booth->category
                        ===
                        Booth::CATEGORY_WILDCARD
                )

                ->values();

        $wildcards =
            $booths

                ->filter(
                    fn (Booth $booth) =>
                        $booth->category
                        ===
                        Booth::CATEGORY_WILDCARD
                )

                ->values();

        if ($wildcards->isEmpty()) {
            return $regular;
        }

        if ($regular->isEmpty()) {
            return $wildcards;
        }

        $result =
            collect();

        /*
         * Position 1 = regular.
         */
        $result->push(
            $regular->shift()
        );

        while (
            $wildcards->isNotEmpty()
        ) {

            /*
             * Add wildcard.
             */
            $result->push(
                $wildcards->shift()
            );

            $remainingWildcards =
                $wildcards->count();

            /*
             * Last Wild Card:
             * add all remaining regular booths.
             */
            if (
                $remainingWildcards
                ===
                0
            ) {

                while (
                    $regular->isNotEmpty()
                ) {
                    $result->push(
                        $regular->shift()
                    );
                }

                break;
            }

            if ($regular->isEmpty()) {
                continue;
            }

            /*
             * Spread remaining regular booths
             * across remaining wildcard gaps.
             */
            $regularToInsert =
                max(
                    1,
                    intdiv(
                        $regular->count(),
                        $remainingWildcards + 1
                    )
                );

            for (
                $i = 0;
                $i < $regularToInsert
                    &&
                    $regular->isNotEmpty();
                $i++
            ) {

                $result->push(
                    $regular->shift()
                );
            }
        }

        while (
            $regular->isNotEmpty()
        ) {

            $result->push(
                $regular->shift()
            );
        }

        return $result->values();
    }
}
