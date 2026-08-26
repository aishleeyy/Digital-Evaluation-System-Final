<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BoothQrCode extends Model
{
    use HasFactory;

    protected $fillable = [
        'booth_id',
        'token',
        'signature',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function booth()
    {
        return $this->belongsTo(Booth::class);
    }
}