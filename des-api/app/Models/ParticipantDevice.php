<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ParticipantDevice extends Model
{
    use HasFactory;

    protected $fillable = [

        'event_id',

        'participant_id',

        'device_identifier_hash',

        'hardware_identifier_hash',

        'first_ip_address',

        'last_ip_address',

        'first_seen_at',

        'last_seen_at',
    ];

    protected $casts = [

        'first_seen_at' =>
            'datetime',

        'last_seen_at' =>
            'datetime',
    ];

    public function participant()
    {
        return $this->belongsTo(
            Participant::class
        );
    }

    public function event()
    {
        return $this->belongsTo(
            Event::class
        );
    }

    /**
     * Admin-facing device ID.
     *
     * This is the stored SHA-256 hash,
     * not the raw browser UUID.
     */
    public function getDisplayIdAttribute():
        string
    {
        return
            'DES-'
            .
            strtoupper(
                $this
                    ->device_identifier_hash
            );
    }

    /**
     * Short display version used by
     * the participants table.
     */
    public function getShortDisplayIdAttribute():
        string
    {
        return
            'DES-'
            .
            strtoupper(
                substr(
                    $this
                        ->device_identifier_hash,
                    0,
                    16
                )
            )
            .
            '...';
    }
}