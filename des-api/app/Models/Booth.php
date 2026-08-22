<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Booth extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected $appends = ['display_name', 'display_logo', 'display_image', 'display_qr', 'display_zone'];

    public const ZONE_NO_ZONE = 'No Zone';

    public const CATEGORY_CENTERPIECE = 'centerpiece';
    public const CATEGORY_BIG_FOUR = 'big_four';
    public const CATEGORY_CONFIRMED = 'confirmed';
    public const CATEGORY_WILDCARD = 'wildcard';

    public static function allowedZones(): array
    {
        return ['Centerpiece', 'Zone 1', 'Zone 2', 'Zone 3', 'Zone 4', self::ZONE_NO_ZONE];
    }

    public static function allowedCategories(): array
    {
        return [self::CATEGORY_CENTERPIECE, self::CATEGORY_BIG_FOUR, self::CATEGORY_CONFIRMED, self::CATEGORY_WILDCARD];
    }

    protected static function booted()
    {
        static::creating(function ($booth) {
            if (empty($booth->qr_code)) {
                $maxId = (int) static::max('id');
                $booth->qr_code = 'DOST-RSTW-BOOTH-' . ($maxId + 1) . '-' . strtoupper(Str::random(5));
            }
            if (empty($booth->code)) {
                $booth->code = $booth->qr_code;
            }
        });
    }

    public function getDisplayNameAttribute()
    {
        return $this->booth_name ?? $this->name ?? 'Exhibitor Booth';
    }

    public function getDisplayLogoAttribute()
    {
        return ($this->use_custom_logo && !empty($this->logo_url)) ? $this->logo_url : null;
    }

    /**
     * Canonical "what image should the UI show for this booth" accessor.
     * Prefers a distinct booth photo (image_url), falls back to the uploaded logo,
     * falls back to null (frontend then shows the default RSTW/Teki visual).
     */
    public function getDisplayImageAttribute()
    {
        if (!empty($this->image_url)) {
            return $this->image_url;
        }

        return $this->getDisplayLogoAttribute();
    }

    public function getDisplayQrAttribute()
    {
        return $this->qr_code ?? $this->code ?? ('DOST-RSTW-BOOTH-' . $this->id);
    }

    public function getDisplayZoneAttribute()
    {
        return $this->zone ?? 'Zone 1';
    }

    public function bingoCardBooths()
    {
        return $this->hasMany(BingoCardBooth::class);
    }
}