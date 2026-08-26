<?php

namespace App\Services;

use App\Models\EventDay;
use App\Models\Participant;
use App\Models\PrizeRelease;
use App\Models\User;
use App\Services\Integrations\GameSystemAdapter;
use Illuminate\Support\Facades\DB;

class PrizeReleaseService
{
    public function __construct(
        private BoothProgressService $progressService,
        private GameSystemAdapter $gameSystemAdapter,
    ) {
    }

    /**
     * Get the existing prize record or create one.
     *
     * If the external Game system is connected,
     * its prize result is used automatically.
     *
     * If it is not connected, the record can remain
     * without a prize until the admin manually enters one.
     */
    public function getOrCreate(
        Participant $participant
    ): PrizeRelease {
        $existing = PrizeRelease::where(
            'participant_id',
            $participant->id
        )->first();

        if ($existing) {
            return $existing;
        }

        $result =
            $this->gameSystemAdapter
                ->getResultForParticipant($participant);

        return PrizeRelease::create([
            'participant_id' =>
                $participant->id,

            'event_id' =>
                $participant->event_id,

            'event_day_id' =>
                $participant->registered_event_day_id,

            'prize_name' =>
                $result['connected']
                    ? $result['prize_name']
                    : null,

            'external_prize_reference' =>
                $result['connected']
                    ? $result['external_reference']
                    : null,

            'prize_source' =>
                $result['connected']
                    ? 'external_game'
                    : 'none',

            'status' =>
                PrizeRelease::STATUS_NOT_RELEASED,
        ]);
    }

    /**
     * Release the participant's prize.
     *
     * The participant must first complete every
     * required booth.
     *
     * The prize may come from:
     *
     * 1. External Game integration, or
     * 2. Manual admin entry.
     */
    public function release(
        Participant $participant,
        User $admin,
        ?EventDay $eventDay = null,
        ?string $manualPrizeName = null
    ): PrizeRelease {
        if (
            !$this->progressService
                ->isComplete($participant)
        ) {
            throw new \RuntimeException(
                'Participant has not completed all required booths.'
            );
        }

        return DB::transaction(
            function () use (
                $participant,
                $admin,
                $eventDay,
                $manualPrizeName
            ) {
                /*
                 * Lock the row so two admins cannot
                 * release the same prize simultaneously.
                 */
                $release =
                    PrizeRelease::where(
                        'participant_id',
                        $participant->id
                    )
                    ->lockForUpdate()
                    ->first();

                if (!$release) {
                    $release =
                        $this->getOrCreate($participant);

                    $release =
                        PrizeRelease::where(
                            'id',
                            $release->id
                        )
                        ->lockForUpdate()
                        ->first();
                }

                if (
                    $release->status ===
                    PrizeRelease::STATUS_RELEASED
                ) {
                    throw new \RuntimeException(
                        'Prize has already been released for this participant.'
                    );
                }

                /*
                 * Admin manually entered the prize
                 * after the participant played the game.
                 */
                $manualPrizeName =
                    $manualPrizeName !== null
                        ? trim($manualPrizeName)
                        : null;

                if (
                    $manualPrizeName !== null &&
                    $manualPrizeName !== ''
                ) {
                    $release->update([
                        'prize_name' =>
                            $manualPrizeName,

                        'prize_source' =>
                            'manual',

                        'external_prize_reference' =>
                            null,
                    ]);

                    $release->refresh();
                }

                /*
                 * Do not release an empty prize.
                 */
                if (
                    !$release->prize_name ||
                    trim($release->prize_name) === ''
                ) {
                    throw new \RuntimeException(
                        'Enter the prize won by the participant before releasing it.'
                    );
                }

                $release->update([
                    'status' =>
                        PrizeRelease::STATUS_RELEASED,

                    'released_at' =>
                        now(),

                    'released_by_admin_id' =>
                        $admin->id,

                    'event_day_id' =>
                        $eventDay?->id ??
                        $release->event_day_id,
                ]);

                return $release->fresh();
            }
        );
    }
}