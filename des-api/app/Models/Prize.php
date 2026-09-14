<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Prize extends Model
{
    use HasFactory;

    public const TYPE_ACTUAL = 'actual';
    public const TYPE_THANK_YOU = 'thank_you';

    protected $guarded = [];

    protected $casts = [
        'initial_inventory' => 'integer',
        'current_inventory' => 'integer',
        'probability_weight' => 'integer',
        'sort_order' => 'integer',
        'is_active' => 'boolean',
        'is_unlimited' => 'boolean',
    ];

    public function event()
    {
        return $this->belongsTo(Event::class);
    }

    public function gameSessions()
    {
        return $this->hasMany(GameSession::class);
    }

    public function isAvailable(): bool
    {
        return $this->is_active
            && $this->probability_weight > 0
            && ($this->is_unlimited || $this->current_inventory > 0);
    }

    public function isThankYouResult(): bool
    {
        if ($this->type === self::TYPE_THANK_YOU) {
            return true;
        }

        $normalizedName = strtolower(
            trim(
                (string) preg_replace(
                    '/[^a-z]+/i',
                    ' ',
                    (string) $this->name
                )
            )
        );

        return $normalizedName === 'thank you';
    }
}
