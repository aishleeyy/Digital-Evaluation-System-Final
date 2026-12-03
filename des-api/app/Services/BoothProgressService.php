<?php

namespace App\Services;

use App\Models\BingoCardBooth;
use App\Models\Booth;
use App\Models\Participant;
use Illuminate\Support\Facades\DB;

class BoothProgressService
{
    public function progress(Participant $participant): array
    {
        $counts = DB::table('bingo_card_booths')
            ->join('bingo_cards', 'bingo_cards.id', '=', 'bingo_card_booths.bingo_card_id')
            ->where('bingo_cards.participant_id', $participant->id)
            ->selectRaw("COUNT(*) AS total, COALESCE(SUM(CASE WHEN bingo_card_booths.status = 'completed' THEN 1 ELSE 0 END), 0) AS completed")
            ->first();
        $total = (int) $counts->total;
        $completed = (int) $counts->completed;
        return ['completed' => $completed, 'total' => $total, 'is_complete' => $total > 0 && $completed >= $total];
    }

    /**
     * Grant the stamp on every unfinished card slot for a booth that has gone inactive,
     * so participants are never stuck on a booth nobody is staffing.
     */
    public function stampInactiveBooth(Booth $booth, ?int $eventDayId): int
    {
        return BingoCardBooth::query()
            ->where('booth_id', $booth->id)
            ->where('status', '!=', 'completed')
            ->update([
                'status' => 'completed',
                'completed_at' => now(),
                'completion_source' => BingoCardBooth::SOURCE_BOOTH_INACTIVE,
                'event_day_id' => $eventDayId,
                'updated_at' => now(),
            ]);
    }

        public function isComplete(Participant $participant): bool
    {
        return $this->progress($participant)['is_complete'];
    }
}
