<?php

use App\Http\Controllers\Api\AdminAuthController;
use App\Http\Controllers\Api\AdminController;
use App\Http\Controllers\Api\BingoCardController;
use App\Http\Controllers\Api\BoothController;
use App\Http\Controllers\Api\EventController;
use App\Http\Controllers\Api\EventDayController;
use App\Http\Controllers\Api\ParticipantController;
use App\Http\Controllers\Api\PrizeController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\ScanController;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;


/*
|--------------------------------------------------------------------------
| Public Health
|--------------------------------------------------------------------------
*/

Route::get(
    '/health',

    fn () =>
        response()->json([
            'status' =>
                'ok',

            'application' =>
                'DES API',
        ])
);


Route::get(
    '/event/settings',

    [
        EventController::class,
        'getSettings',
    ]
);


/*
|--------------------------------------------------------------------------
| Admin Authentication
|--------------------------------------------------------------------------
*/

Route::post(
    '/admin/login',

    [
        AdminAuthController::class,
        'login',
    ]
);


/*
|--------------------------------------------------------------------------
| Authenticated Admin
|--------------------------------------------------------------------------
*/

Route::middleware(
    'auth:sanctum'
)
    ->group(
        function () {

            /*
            |--------------------------------------------------------------------------
            | Authentication
            |--------------------------------------------------------------------------
            */

            Route::get(
                '/admin/me',

                [
                    AdminAuthController::class,
                    'me',
                ]
            );


            Route::post(
                '/admin/logout',

                [
                    AdminAuthController::class,
                    'logout',
                ]
            );


            /*
            |--------------------------------------------------------------------------
            | Events
            |--------------------------------------------------------------------------
            */

            Route::get(
                '/admin/events',

                [
                    EventController::class,
                    'index',
                ]
            );


            Route::post(
                '/admin/events',

                [
                    EventController::class,
                    'store',
                ]
            );


            Route::get(
                '/admin/events/settings',

                [
                    EventController::class,
                    'getSettings',
                ]
            );


            Route::put(
                '/admin/events/settings',

                [
                    EventController::class,
                    'updateSettings',
                ]
            );


            Route::get(
                '/admin/events/required-booth-options',

                [
                    EventController::class,
                    'requiredBoothOptions',
                ]
            );


            Route::get(
                '/admin/events/{event}',

                [
                    EventController::class,
                    'show',
                ]
            );


            Route::put(
                '/admin/events/{event}',

                [
                    EventController::class,
                    'update',
                ]
            );


            Route::delete(
                '/admin/events/{event}',

                [
                    EventController::class,
                    'destroy',
                ]
            );


            Route::post(
                '/admin/events/{event}/activate',

                [
                    EventController::class,
                    'activate',
                ]
            );


            Route::post(
                '/admin/events/{event}/disable',

                [
                    EventController::class,
                    'disable',
                ]
            );


            /*
            |--------------------------------------------------------------------------
            | Event Days
            |--------------------------------------------------------------------------
            */

            Route::get(
                '/admin/event-days',

                [
                    EventDayController::class,
                    'index',
                ]
            );


            Route::post(
                '/admin/event-days',

                [
                    EventDayController::class,
                    'store',
                ]
            );


            Route::delete(
                '/admin/event-days/{eventDay}',

                [
                    EventDayController::class,
                    'destroy',
                ]
            );


            Route::post(
                '/admin/event-days/{eventDay}/open',

                [
                    EventDayController::class,
                    'open',
                ]
            );


            Route::post(
                '/admin/event-days/{eventDay}/close',

                [
                    EventDayController::class,
                    'close',
                ]
            );


            Route::post(
                '/admin/event-days/{eventDay}/archive',

                [
                    EventDayController::class,
                    'archive',
                ]
            );


            /*
            |--------------------------------------------------------------------------
            | Booths
            |--------------------------------------------------------------------------
            */

            Route::get(
                '/admin/booths',

                [
                    BoothController::class,
                    'index',
                ]
            );


            Route::post(
                '/admin/booths',

                [
                    BoothController::class,
                    'store',
                ]
            );


            Route::get(
                '/admin/booths/{booth}',

                [
                    BoothController::class,
                    'show',
                ]
            );


            Route::put(
                '/admin/booths/{booth}',

                [
                    BoothController::class,
                    'update',
                ]
            );


            Route::delete(
                '/admin/booths/{booth}',

                [
                    BoothController::class,
                    'destroy',
                ]
            );


            Route::get(
                '/admin/booths/{booth}/qr',

                [
                    BoothController::class,
                    'showQr',
                ]
            );


            /*
            |--------------------------------------------------------------------------
            | Reports
            |--------------------------------------------------------------------------
            |
            | Excel is now XLSX instead of CSV.
            |--------------------------------------------------------------------------
            */

            Route::get(
                '/admin/reports/filter-options',

                [
                    ReportController::class,
                    'filterOptions',
                ]
            );


            Route::get(
                '/admin/reports/{report}.{format}',

                [
                    ReportController::class,
                    'download',
                ]
            )
                ->whereIn(
                    'report',
                    [
                        'participants',
                        'booths',
                        'booth-summary',
                        'prize-release',
                        'daily-summary',
                    ]
                )
                ->whereIn(
                    'format',
                    [
                        'xlsx',
                        'pdf',
                    ]
                );


            /*
            |--------------------------------------------------------------------------
            | Dashboard
            |--------------------------------------------------------------------------
            */

            Route::get(
                '/admin/dashboard',

                [
                    AdminController::class,
                    'dashboard',
                ]
            );


            /*
            |--------------------------------------------------------------------------
            | Participants
            |--------------------------------------------------------------------------
            */

            Route::get(
                '/admin/participants',

                [
                    ParticipantController::class,
                    'adminIndex',
                ]
            );


            Route::get(
                '/admin/participants/lookup',

                [
                    ParticipantController::class,
                    'lookupByCode',
                ]
            );


            Route::get(
                '/admin/participants/{participant}',

                [
                    ParticipantController::class,
                    'adminShow',
                ]
            );


            Route::post(
                '/admin/participants/{participant}/release-prize',

                [
                    PrizeController::class,
                    'release',
                ]
            );
        }
    );


/*
|--------------------------------------------------------------------------
| Public Scanning
|--------------------------------------------------------------------------
*/

Route::post(
    '/scan/verify',

    [
        ScanController::class,
        'verify',
    ]
);


Route::post(
    '/scan/complete',

    [
        ScanController::class,
        'complete',
    ]
);


/*
|--------------------------------------------------------------------------
| Participant
|--------------------------------------------------------------------------
*/

Route::post(
    '/participants/register',

    [
        ParticipantController::class,
        'register',
    ]
);


Route::post(
    '/participants/resume',

    [
        ParticipantController::class,
        'resume',
    ]
);


Route::get(
    '/participants/{participant}/prize-status',

    [
        ParticipantController::class,
        'prizeStatus',
    ]
);


/*
|--------------------------------------------------------------------------
| Bingo
|--------------------------------------------------------------------------
*/

Route::post(
    '/bingo-card/generate',

    [
        BingoCardController::class,
        'generate',
    ]
);


Route::get(
    '/bingo-card',

    [
        BingoCardController::class,
        'show',
    ]
);


/*
|--------------------------------------------------------------------------
| Sanctum User
|--------------------------------------------------------------------------
*/

Route::get(
    '/user',

    function (
        Request $request
    ) {

        return $request->user();
    }
)
    ->middleware(
        'auth:sanctum'
    );