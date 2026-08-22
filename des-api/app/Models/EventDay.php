<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class EventDay extends Model
{
    use HasFactory;

    public const STATUS_UPCOMING = 'UPCOMING';
    public const STATUS_OPEN = 'OPEN';
    public const STATUS_CLOSED = 'CLOSED';
    public const STATUS_ARCHIVED = 'ARCHIVED';

    protected $fillable = [
        'event_id',
        'day_number',
        'event_date',
        'status',
        'opened_at',
        'closed_at',
        'archived_at',
    ];

    protected $casts = [
        'event_date' => 'date',
        'opened_at' => 'datetime',
        'closed_at' => 'datetime',
        'archived_at' => 'datetime',
    ];

    public function event()
    {
        return $this->belongsTo(Event::class);
    }

    public function boothCompletions()
    {
        return $this->hasMany(BingoCardBooth::class);
    }

    public function prizeReleases()
    {
        return $this->hasMany(PrizeRelease::class);
    }
}
