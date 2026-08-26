<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AdminAuthorizationQr extends Model
{
    protected $guarded = [];

    protected $casts = [
        'rotated_at' => 'datetime',
    ];
}
