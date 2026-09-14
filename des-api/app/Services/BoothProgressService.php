<?php

namespace App\Services;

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

    public function isComplete(Participant $participant): bool
    {
        return $this->progress($participant)['is_complete'];
    }
}
