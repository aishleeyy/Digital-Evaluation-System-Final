<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Evaluation extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected $casts = [
        'inclusive_sectors' => 'array',
    ];

    public function participant()
    {
        return $this->belongsTo(Participant::class);
    }

    public function answers()
    {
        return $this->hasMany(EvaluationAnswer::class);
    }

    public function gameSession()
    {
        return $this->hasOne(GameSession::class);
    }
}
