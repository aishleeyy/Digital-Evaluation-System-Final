<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BingoCard extends Model
{
    use HasFactory;

    protected $fillable = [
        'participant_id',
    ];

    public function participant()
    {
        return $this->belongsTo(
            Participant::class
        );
    }

    public function boothAssignments()
    {
        return $this
            ->hasMany(
                BingoCardBooth::class
            )
            ->orderBy(
                'bingo_card_booths.id'
            );
    }
}