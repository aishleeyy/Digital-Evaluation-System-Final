<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SystemLaunchAudit extends Model
{
    public const ACTION_LAUNCH = 'LAUNCH';
    public const ACTION_STOP = 'STOP';
    public const ACTION_REOPEN = 'REOPEN';

    protected $fillable = [
        'event_id',
        'event_day_id',
        'admin_id',
        'action',
        'archive_batch_id',
        'performed_at',
        'metadata',
    ];

    protected $casts = [
        'performed_at' => 'datetime',
        'metadata' => 'array',
    ];
}
