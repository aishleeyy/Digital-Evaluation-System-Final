<?php

namespace App\Services;

use App\Models\Prize;
use Illuminate\Support\Collection;

class PrizeInventory
{
    public function available(int $eventId, bool $lock = false): Collection
    {
        $query = Prize::where('event_id', $eventId)->where('is_active', true)
            ->where('current_inventory', '>', 0)->orderBy('sort_order')->orderBy('id');
        return ($lock ? $query->lockForUpdate() : $query)->get();
    }

    public function percentage(Prize $prize, int $total): float
    {
        return $prize->isAvailable() && $total > 0
            ? round(100 * $prize->current_inventory / $total, 4) : 0;
    }

    public function draw(Collection $prizes): Prize
    {
        $ticket = random_int(1, (int) $prizes->sum('current_inventory'));
        foreach ($prizes as $prize) {
            $ticket -= $prize->current_inventory;
            if ($ticket <= 0) {
                return $prize;
            }
        }
        throw new \LogicException('Inventory changed during a locked draw.');
    }
}
