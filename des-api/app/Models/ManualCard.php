<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ManualCard extends Model
{
    use HasFactory, SoftDeletes;

    public const PRIZE_STATUS_CLAIMED =
        'CLAIMED';

    public const PRIZE_STATUS_UNCLAIMED =
        'UNCLAIMED';

    protected $fillable = [
        'event_id',
        'participant_id',
        'event_day_id',
        'admin_id',
        'card_number',
        'prize_name',
        'prize_status',
        'contact_number',
        'booth_completed',
        'evaluation_completed',
        'registered_at',
    ];

    protected $casts = [
        'registered_at' =>
            'datetime',

        'booth_completed' =>
            'boolean',

        'evaluation_completed' =>
            'boolean',
    ];

    public function event()
    {
        return $this->belongsTo(
            Event::class
        );
    }

    public function participant()
    {
        return $this->belongsTo(
            Participant::class
        );
    }

    public function eventDay()
    {
        return $this->belongsTo(
            EventDay::class
        );
    }

    public function admin()
    {
        return $this->belongsTo(
            User::class,
            'admin_id'
        );
    }
}
