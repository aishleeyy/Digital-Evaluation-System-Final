<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Event extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'venue',
        'start_date',
        'end_date',
        'status',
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