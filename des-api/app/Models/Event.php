<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Event extends Model
{
    use HasFactory;

    public const SYSTEM_NOT_LIVE = 'NOT_LIVE';
    public const SYSTEM_LIVE = 'LIVE';
    public const SYSTEM_STOPPED = 'STOPPED';

    protected $fillable = [
        'name',
        'venue',
        'start_date',
        'end_date',
        'status',
        'is_live',
        'system_status',
        'launched_at',
        'launched_by',
        'stopped_at',
        'stopped_by',
        'stopped_event_day_id',
        'shutdown_batch_id',
        'reopened_at',
        'reopened_by',
        'minimum_required_booth_visits',
        'quota_centerpiece',
        'quota_big_four',
        'quota_confirmed',
        'quota_wildcard',
        'total_required_booths',
        'prize_code_validity_minutes',
        'low_stock_threshold',
        'booth_requirement_mode',
        'centerpiece_always_included',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'is_live' => 'boolean',
        'launched_at' => 'datetime',
        'stopped_at' => 'datetime',
        'reopened_at' => 'datetime',

        'quota_centerpiece' => 'integer',
        'quota_big_four' => 'integer',
        'quota_confirmed' => 'integer',
        'quota_wildcard' => 'integer',
        'total_required_booths' => 'integer',

        'centerpiece_always_included' => 'boolean',
    ];

    public const MODE_FIXED_QUOTAS = 'fixed_quotas';

    public const MODE_FLEXIBLE_SELECTION = 'flexible_selection';

    /**
     * Booths belonging to the event.
     */
    public function booths()
    {
        return $this->hasMany(
            Booth::class
        );
    }

    /**
     * Event days.
     *
     * IMPORTANT:
     * The relationship only returns existing database rows.
     *
     * It does not generate event days from start_date/end_date.
     */
    public function eventDays()
    {
        return $this->hasMany(
            EventDay::class
        )
            ->orderBy('event_date')
            ->orderBy('id');
    }

    public function launchedBy()
    {
        return $this->belongsTo(
            User::class,
            'launched_by'
        );
    }

    public function stoppedBy()
    {
        return $this->belongsTo(User::class, 'stopped_by');
    }

    public function reopenedBy()
    {
        return $this->belongsTo(User::class, 'reopened_by');
    }

    public function stoppedEventDay()
    {
        return $this->belongsTo(EventDay::class, 'stopped_event_day_id');
    }

    public function launchAudits()
    {
        return $this->hasMany(SystemLaunchAudit::class);
    }

    /**
     * Explicitly required booths.
     */
    public function requiredBooths()
    {
        return $this->belongsToMany(
            Booth::class,
            'event_required_booths'
        )
            ->withTimestamps();
    }

    public function isFlexibleSelectionMode(): bool
    {
        return $this->booth_requirement_mode
            === self::MODE_FLEXIBLE_SELECTION;
    }
}
