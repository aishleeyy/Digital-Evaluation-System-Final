<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Booth extends Model
{
    use HasFactory, \Illuminate\Database\Eloquent\SoftDeletes;

    protected $guarded = [];

    protected $appends = [
        'display_name',
        'display_logo',
        'display_image',
        'display_qr',
        'display_zone',
    ];

    public const STATUS_ACTIVE = 'active';
    public const STATUS_INACTIVE = 'inactive';

    public const CATEGORY_CENTERPIECE = 'centerpiece';
    public const CATEGORY_BIG_FOUR = 'big_four';
    public const CATEGORY_CONFIRMED = 'confirmed';
    public const CATEGORY_WILDCARD = 'wildcard';


    public static function allowedZones(): array
    {
        return [
            'Centerpiece',
            'Zone 1',
            'Zone 2',
            'Zone 3',
            'Zone 4',
            'Zone U',
            'No Zone',
        ];
    }


    public static function allowedCategories(): array
    {
        return [
            self::CATEGORY_CENTERPIECE,
            self::CATEGORY_BIG_FOUR,
            self::CATEGORY_CONFIRMED,
            self::CATEGORY_WILDCARD,
        ];
    }


    protected static function booted()
    {
        static::creating(function ($booth) {

            if (empty($booth->qr_code)) {

                $maxId =
                    (int) static::withTrashed()->max('id');

                $booth->qr_code =
                    'DOST-RSTW-BOOTH-'
                    . ($maxId + 1)
                    . '-'
                    . strtoupper(
                        Str::random(5)
                    );
            }

            if (empty($booth->code)) {

                $booth->code =
                    $booth->qr_code;
            }
        });
    }


    public function isActive(): bool
    {
        return !$this->trashed() && $this->status === self::STATUS_ACTIVE;
    }


    public function getDisplayNameAttribute(): string
    {
        return $this->booth_name
            ?? $this->name
            ?? 'Exhibitor Booth';
    }


    public function getDisplayLogoAttribute(): ?string
    {
        if (
            !$this->use_custom_logo
            ||
            empty($this->logo_url)
        ) {
            return null;
        }

        return $this->resolveMediaUrl(
            $this->logo_url
        );
    }


    public function getDisplayImageAttribute(): ?string
    {
        /*
         * Prefer image_url if a separate
         * booth image exists.
         */
        if (!empty($this->image_url)) {

            $image =
                $this->resolveMediaUrl(
                    $this->image_url
                );

            if ($image) {
                return $image;
            }
        }

        /*
         * Otherwise use custom logo.
         */
        return $this->display_logo;
    }


    public function getDisplayQrAttribute(): string
    {
        return $this->qr_code
            ?? $this->code
            ?? (
                'DOST-RSTW-BOOTH-'
                . $this->id
            );
    }


    public function getDisplayZoneAttribute(): string
    {
        return $this->zone
            ?? 'Zone 1';
    }


    /**
     * Resolve:
     *
     * NEW FORMAT:
     * booths/abc.png
     *
     * OLD FORMAT:
     * storage/booths/abc.png
     *
     * OLD FULL URL:
     * http://localhost:8000/storage/booths/abc.png
     */
    private function resolveMediaUrl(
        ?string $storedValue
    ): ?string {
        if (!$storedValue) {
            return null;
        }

        $value =
            trim(
                str_replace(
                    '\\',
                    '/',
                    $storedValue
                )
            );

        if ($value === '') {
            return null;
        }


        /*
        |--------------------------------------------------------------------------
        | Extract path from an old full URL
        |--------------------------------------------------------------------------
        */

        if (
            Str::startsWith(
                $value,
                [
                    'http://',
                    'https://',
                ]
            )
        ) {
            $path =
                parse_url(
                    $value,
                    PHP_URL_PATH
                );

            if (!is_string($path)) {
                return null;
            }

            $value =
                ltrim(
                    $path,
                    '/'
                );
        }


        /*
        |--------------------------------------------------------------------------
        | NEW PUBLIC BOOTH IMAGE
        |--------------------------------------------------------------------------
        |
        | database:
        | booths/image.png
        |
        | physical:
        | public/booths/image.png
        |--------------------------------------------------------------------------
        */

        if (
            Str::startsWith(
                $value,
                'booths/'
            )
        ) {
            $physicalFile =
                public_path(
                    $value
                );

            if (
                !is_file(
                    $physicalFile
                )
            ) {
                return null;
            }

            return '/'
                . ltrim(
                    $value,
                    '/'
                );
        }


        /*
        |--------------------------------------------------------------------------
        | LEGACY STORAGE IMAGE
        |--------------------------------------------------------------------------
        */

        if (
            Str::startsWith(
                $value,
                'storage/'
            )
        ) {
            $storagePath =
                Str::after(
                    $value,
                    'storage/'
                );

            if (
                Storage::disk('public')
                    ->exists(
                        $storagePath
                    )
            ) {
                return '/storage/'
                    . ltrim(
                        $storagePath,
                        '/'
                    );
            }

            return null;
        }


        /*
         * Some older records may contain:
         *
         * booths/filename inside storage/app/public.
         *
         * Check storage as final fallback.
         */
        if (
            Storage::disk('public')
                ->exists(
                    $value
                )
        ) {
            return '/storage/'
                . ltrim(
                    $value,
                    '/'
                );
        }


        return null;
    }


    private function currentBaseUrl(): string
    {
        /*
         * During normal HTTP requests,
         * use whatever host actually opened
         * the Laravel API.
         *
         * localhost:
         * http://localhost:8000
         *
         * LAN:
         * http://192.168.x.x:8000
         */
        if (!app()->runningInConsole()) {

            try {

                return rtrim(
                    request()
                        ->getSchemeAndHttpHost(),
                    '/'
                );

            } catch (\Throwable $exception) {
                // Fall back to APP_URL.
            }
        }

        return rtrim(
            (string) config(
                'app.url'
            ),
            '/'
        );
    }


    public function bingoCardBooths()
    {
        return $this->hasMany(
            BingoCardBooth::class
        );
    }
}
