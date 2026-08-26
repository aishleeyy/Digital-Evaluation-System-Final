<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Participant extends Model
{
    use HasFactory;

    protected $guarded = [];

    public function event()
    {
        return $this->belongsTo(Event::class);
    }

    public function registeredEventDay()
    {
        return $this->belongsTo(EventDay::class, 'registered_event_day_id');
    }

    public function session()
    {
        return $this->hasOne(ParticipantSession::class);
    }

    public function device()
    {
        return $this->hasOne(ParticipantDevice::class);
    }

    public function bingoCard()
    {
        return $this->hasOne(BingoCard::class);
    }

    public function prizeRelease()
    {
        return $this->hasOne(PrizeRelease::class);
    }

    public function evaluation()
    {
        return $this->hasOne(Evaluation::class);
    }

    public function manualCard()
    {
        return $this->hasOne(ManualCard::class);
    }

    public function gameSession()
    {
        return $this->hasOne(GameSession::class);
    }
}