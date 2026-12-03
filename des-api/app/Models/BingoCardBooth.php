<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BingoCardBooth extends Model
{
    use HasFactory;

    protected $fillable = [
        'bingo_card_id',
        'booth_id',
        'scanned_booth_id',
        'status',
        'completed_at',
        'event_day_id',
        'completion_source',
    ];

    public const SOURCE_BOOTH_INACTIVE = 'booth_inactive';

    protected $casts = [
        'completed_at' =>
            'datetime',
    ];

    public function eventDay()
    {
        return $this->belongsTo(
            EventDay::class
        );
    }

    public function bingoCard()
    {
        return $this->belongsTo(
            BingoCard::class
        );
    }

    /**
     * Booth represented by the Bingo slot.
     *
     * For wildcard slots, this acts as
     * the wildcard placeholder.
     */
    public function booth()
    {
        return $this->belongsTo(
            Booth::class
        )->withTrashed();
    }

    /**
     * Actual booth QR that was scanned.
     *
     * Especially useful for Wild Cards because
     * a wildcard can accept another eligible booth.
     */
    public function scannedBooth()
    {
        return $this->belongsTo(
            Booth::class,
            'scanned_booth_id'
        )->withTrashed();
    }
}