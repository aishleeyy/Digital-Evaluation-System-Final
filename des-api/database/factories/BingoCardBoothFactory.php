<?php

namespace Database\Factories;

use App\Models\BingoCard;
use App\Models\Booth;
use Illuminate\Database\Eloquent\Factories\Factory;

class BingoCardBoothFactory extends Factory
{
    public function definition(): array
    {
        return [
            'bingo_card_id' => BingoCard::factory(),
            'booth_id' => Booth::factory(),
            'status' => 'assigned',
        ];
    }
}