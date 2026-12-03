<?php

namespace App\Services;

use App\Models\Prize;
use Illuminate\Support\Collection;

class PrizeInventory
{
    public function available(int $eventId, bool $lock = false, ?int $eventDayId = null): Collection
    {
        $query = Prize::where('event_id', $eventId)
            ->when($eventDayId, fn ($q) => $q->where('event_day_id', $eventDayId))
            ->where('is_active', true)->where('probability_weight', '>', 0)
            ->where('current_inventory', '>', 0)->orderBy('sort_order')->orderBy('id');
        return ($lock ? $query->lockForUpdate() : $query)->get();
    }

    public function tickets(Prize $prize): int
    {
        return $prize->isAvailable() ? $prize->current_inventory * $prize->probability_weight : 0;
    }

    /** Unrounded probabilities are for audit; ticket selection never uses rounded percentages. */
    public function exactProbabilities(Collection $prizes): array
    {
        $result = [];
        foreach ($prizes->groupBy(fn ($prize) => $prize->event_day_id ?? 0) as $pool) {
            $total = $pool->sum(fn ($prize) => $this->tickets($prize));
            foreach ($pool as $prize) $result[$prize->id] = $total > 0 ? 100 * ($this->tickets($prize) / $total) : 0.0;
        }
        return $result;
    }

    /** Four-decimal display percentages, apportioned to total exactly 100% per day. */
    public function probabilities(Collection $prizes): array
    {
        $result = [];
        foreach ($prizes->groupBy(fn (Prize $prize) => $prize->event_day_id ?? 0) as $dayPrizes) {
            $total = $dayPrizes->sum(fn (Prize $prize) => $this->tickets($prize));
            $units = [];
            $fractions = [];
            foreach ($dayPrizes as $prize) {
                $raw = $total > 0 ? $this->tickets($prize) / $total * 1000000 : 0;
                $units[$prize->id] = (int) floor($raw);
                if ($this->tickets($prize) > 0) $fractions[$prize->id] = $raw - floor($raw);
            }
            arsort($fractions, SORT_NUMERIC);
            $remaining = $total > 0 ? 1000000 - array_sum($units) : 0;
            foreach (array_keys($fractions) as $id) {
                if ($remaining-- <= 0) break;
                $units[$id]++;
            }
            foreach ($units as $id => $value) $result[$id] = $value / 10000;
        }
        return $result;
    }

    public function draw(Collection $prizes): Prize
    {
        $total = $prizes->sum(fn (Prize $prize) => $this->tickets($prize));
        if ($total <= 0) throw new \LogicException('No eligible prize inventory.');
        $ticket = $this->randomTicket($total);
        foreach ($prizes as $prize) {
            $ticket -= $this->tickets($prize);
            if ($ticket <= 0) return $prize;
        }
        throw new \LogicException('Inventory changed during a locked draw.');
    }

    protected function randomTicket(int $total): int
    {
        return random_int(1, $total);
    }

    public static function defaults(string $name, string $type): array
    {
        if ($type === Prize::TYPE_THANK_YOU || preg_match('/^(thank\s*you|no\s*prize)$/i', trim($name))) {
            return ['value_tier' => 'No Prize', 'probability_weight' => 10];
        }
        $amount = preg_replace('/^(?:₱|PHP|P)\s*/iu', '', trim($name));
        return match ($amount) {
            '500' => ['value_tier' => 'Grand Prize', 'probability_weight' => 1],
            '100' => ['value_tier' => 'High Value', 'probability_weight' => 2],
            '50' => ['value_tier' => 'Medium Value', 'probability_weight' => 4],
            '20' => ['value_tier' => 'Low Value', 'probability_weight' => 6],
            default => ['value_tier' => 'Consolation', 'probability_weight' => 8],
        };
    }
}
