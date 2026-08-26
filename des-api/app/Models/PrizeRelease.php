<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PrizeRelease extends Model
{
    use HasFactory;

    public const STATUS_NOT_RELEASED = 'NOT_RELEASED';
    public const STATUS_RELEASED = 'RELEASED';

    protected $fillable = [
        'participant_id',
        'event_id',
        'event_day_id',
        'prize_name',
        'external_prize_reference',
        'prize_source',
        'status',
        'released_at',
        'released_by_admin_id',
    ];

    protected $casts = [
        'released_at' => 'datetime',
    ];

    public function participant()
    {
        return $this->belongsTo(Participant::class);
    }

    public function event()
    {
        return $this->belongsTo(Event::class);
    }

    public function eventDay()
    {
        return $this->belongsTo(EventDay::class);
    }

    public function releasedBy()
    {
        return $this->belongsTo(User::class, 'released_by_admin_id');
    }
}
