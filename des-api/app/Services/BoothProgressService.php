<?php

namespace App\Services;

use App\Models\Participant;

class BoothProgressService
{
    public function progress(Participant $participant): array
    {
        $card = $participant->bingoCard()->with('boothAssignments')->first();

        $total = $card?->boothAssignments->count() ?? 0;
        $completed = $card?->boothAssignments->where('status', 'completed')->count() ?? 0;

        return [
            'completed' => $completed,
            'total' => $total,
            'is_complete' => $total > 0 && $completed >= $total,
        ];
    }

    public function isComplete(Participant $participant): bool
    {
        return $this->progress($participant)['is_complete'];
    }
}
