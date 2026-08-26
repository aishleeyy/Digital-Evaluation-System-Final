<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class GameSession extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected $casts = [
        'wheel_spun' => 'boolean',
        'spun_at' => 'datetime',
        'code_revealed_at' => 'datetime',
        'code_expires_at' => 'datetime',
        'claimed_at' => 'datetime',
    ];

    public function participant()
    {
        return $this->belongsTo(Participant::class);
    }

    public function evaluation()
    {
        return $this->belongsTo(Evaluation::class);
    }

    public function prize()
    {
        return $this->belongsTo(Prize::class);
    }
}
