<?php

use App\Http\Controllers\Api\AdminAuthController;
use App\Http\Controllers\Api\AdminAuthorizationController;
use App\Http\Controllers\Api\AdminManagementController;
use App\Http\Controllers\Api\AdminController;
use App\Http\Controllers\Api\BingoCardController;
use App\Http\Controllers\Api\BoothController;
use App\Http\Controllers\Api\EventController;
use App\Http\Controllers\Api\EventDayController;
use App\Http\Controllers\Api\EvaluationController;
use App\Http\Controllers\Api\PrizeCatalogController;
use App\Http\Controllers\Api\SpinController;
use App\Http\Controllers\Api\SystemLaunchController;
use App\Http\Controllers\Api\ParticipantController;
use App\Http\Controllers\Api\ManualCardController;
use App\Http\Controllers\Api\PrizeController;
use App\Http\Controllers\Api\PrizeClaimController;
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

Route::get(
    '/event/availability',

    [
        EventController::class,
        'getAvailability',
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
)->middleware('throttle:admin-login');


/*
|--------------------------------------------------------------------------
| Authenticated Admin
|--------------------------------------------------------------------------
*/

Route::middleware(
    ['auth:sanctum', \App\Http\Middleware\ProtectEventSetup::class, \App\Http\Middleware\RecordOperation::class]
)
    ->group(
        function () {
            Route::post('/admin/system-archive-data', \App\Http\Controllers\Api\SystemArchiveDataController::class)->middleware('throttle:5,1');

            Route::get('/admin/archives', [\App\Http\Controllers\Api\ArchiveController::class, 'index']);
            Route::get('/admin/archives/batches', [\App\Http\Controllers\Api\ArchiveController::class, 'batches']);
            Route::get('/admin/archives/{archive}', [\App\Http\Controllers\Api\ArchiveController::class, 'show'])->whereNumber('archive');
            Route::post('/admin/archives/{archive}/restore', [\App\Http\Controllers\Api\ArchiveController::class, 'restore'])->whereNumber('archive');
            Route::post('/admin/archives/batches/{batch}/restore', [\App\Http\Controllers\Api\ArchiveController::class, 'restoreBatch'])->middleware('throttle:5,1');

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
            | System Launch Lifecycle
            |--------------------------------------------------------------------------
            */

            Route::get(
                '/admin/system-launch/status',
                [
                    SystemLaunchController::class,
                    'status',
                ]
            );


            Route::post(
                '/admin/system-launch/validate',
                [
                    SystemLaunchController::class,
                    'validateLaunch',
                ]
            );


            Route::post(
                '/admin/system-launch',
                [
                    SystemLaunchController::class,
                    'launch',
                ]
            );


            Route::post(
                '/admin/system-launch/stop',
                [
                    SystemLaunchController::class,
                    'stop',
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

            Route::patch(
                '/admin/manual-cards/{manualCard}/release-prize',
                [ManualCardController::class, 'releasePrize']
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

            Route::post('/admin/event-days', [EventDayController::class, 'store']);

            Route::delete(
                '/admin/event-days/{eventDay}',

                [
                    EventDayController::class,
                    'destroy',
                ]
            );


            Route::post(
                '/admin/event-days/{eventDay}/reopen',

                [
                    EventDayController::class,
                    'reopen',
                ]
            );

            Route::post(
                '/admin/event-days/{eventDay}/archive',

                [
                    EventDayController::class,
                    'archive',
                ]
            );

            Route::post(
                '/admin/event-days/{eventDay}/restore',

                [
                    EventDayController::class,
                    'restore',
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


            Route::patch(
                '/admin/booths/{booth}/status',

                [
                    BoothController::class,
                    'updateStatus',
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
                        'evaluation-summary',
                        'evaluation-feedback',
                        'evaluation-responses',
                        'activity-log',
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
                '/admin/participants/{participant}/evaluation-bypass',
                [ParticipantController::class, 'grantEvaluationBypass']
            );


            /*
             * Existing legacy prize release
             * route is left intact.
             */
            Route::post(
                '/admin/participants/{participant}/release-prize',

                [
                    PrizeController::class,
                    'release',
                ]
            );


            /*
            |--------------------------------------------------------------------------
            | Prize Claim Verification
            |--------------------------------------------------------------------------
            */

            Route::get(
                '/admin/participants/{participant}/prize-flow-status',

                [
                    PrizeClaimController::class,
                    'status',
                ]
            );


            Route::post(
                '/admin/prize-claims/verify',

                [
                    PrizeClaimController::class,
                    'verifyQr',
                ]
            );


            Route::post(
                '/admin/participants/{participant}/confirm-prize-release',

                [
                    PrizeClaimController::class,
                    'confirmRelease',
                ]
            );


            /*
            |--------------------------------------------------------------------------
            | Manual Card Management
            |--------------------------------------------------------------------------
            */

            Route::get(
                '/admin/manual-cards',

                [
                    ManualCardController::class,
                    'index',
                ]
            );


            Route::post(
                '/admin/manual-cards',

                [
                    ManualCardController::class,
                    'store',
                ]
            );


            Route::get(
                '/admin/manual-cards/{manualCard}',

                [
                    ManualCardController::class,
                    'show',
                ]
            );


            Route::put(
                '/admin/manual-cards/{manualCard}',

                [
                    ManualCardController::class,
                    'update',
                ]
            );


            Route::delete(
                '/admin/manual-cards/{manualCard}',

                [
                    ManualCardController::class,
                    'destroy',
                ]
            );


            /*
            |--------------------------------------------------------------------------
            | Shared Admin Authorization QR
            |--------------------------------------------------------------------------
            */

            /*
             * POST instead of GET because the
             * password is submitted in the body.
             */
            Route::post(
                '/admin/authorization-qr',

                [
                    AdminAuthorizationController::class,
                    'showSharedQr',
                ]
            );


            Route::post(
                '/admin/authorize-action',

                [
                    AdminAuthorizationController::class,
                    'authorizeAction',
                ]
            );


            /*
            |--------------------------------------------------------------------------
            | Admin Management
            |--------------------------------------------------------------------------
            */

            Route::get(
                '/admin/manage-admins',

                [
                    AdminManagementController::class,
                    'index',
                ]
            );


            Route::post(
                '/admin/manage-admins',

                [
                    AdminManagementController::class,
                    'store',
                ]
            );


            Route::put(
                '/admin/manage-admins/{admin}',

                [
                    AdminManagementController::class,
                    'update',
                ]
            );


            Route::delete(
                '/admin/manage-admins/{admin}',

                [
                    AdminManagementController::class,
                    'destroy',
                ]
            );


            /*
            |--------------------------------------------------------------------------
            | Evaluation Management
            |--------------------------------------------------------------------------
            */

            Route::get(
                '/admin/evaluations',

                [
                    EvaluationController::class,
                    'adminIndex',
                ]
            );


            Route::get(
                '/admin/evaluation-questions',

                [
                    EvaluationController::class,
                    'adminQuestions',
                ]
            );


            Route::post(
                '/admin/evaluation-questions',

                [
                    EvaluationController::class,
                    'storeQuestion',
                ]
            );


            Route::put(
                '/admin/evaluation-questions/{question}',

                [
                    EvaluationController::class,
                    'updateQuestion',
                ]
            );


            Route::delete(
                '/admin/evaluation-questions/{question}',

                [
                    EvaluationController::class,
                    'destroyQuestion',
                ]
            );


            /*
            |--------------------------------------------------------------------------
            | Prize Management
            |--------------------------------------------------------------------------
            */


            Route::get(
                '/admin/prizes',

                [
                    PrizeCatalogController::class,
                    'index',
                ]
            );

            Route::get(
                '/admin/prizes/winners',
                [
                    PrizeCatalogController::class,
                    'winners',
                ]
            );


            Route::post(
                '/admin/prizes',

                [
                    PrizeCatalogController::class,
                    'store',
                ]
            );


            Route::put(
                '/admin/prizes/{prize}',

                [
                    PrizeCatalogController::class,
                    'update',
                ]
            );


            Route::delete(
                '/admin/prizes/{prize}',

                [
                    PrizeCatalogController::class,
                    'destroy',
                ]
            );

            Route::get(
                '/admin/prizes-archived',

                [
                    PrizeCatalogController::class,
                    'archived',
                ]
            );

            Route::post(
                '/admin/prizes/{archive}/restore',

                [
                    \App\Http\Controllers\Api\ArchiveController::class,
                    'restore',
                ]
            );
        }
    );


/*
|--------------------------------------------------------------------------
| Public Scanning
|--------------------------------------------------------------------------
*/

Route::middleware(['system.operational', \App\Http\Middleware\RecordOperation::class])->group(function () {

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
)->middleware('participant.session');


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
    '/participants/plan-b/register',
    [ParticipantController::class, 'registerPlanB']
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
)->middleware('participant.session');


/*
|--------------------------------------------------------------------------
| Evaluation + Spin the Wheel
|--------------------------------------------------------------------------
*/

Route::get(
    '/participants/{participant}/evaluation/status',

    [
        EvaluationController::class,
        'status',
    ]
)->middleware('participant.session');


Route::get(
    '/participants/{participant}/evaluation/questions',

    [
        EvaluationController::class,
        'questions',
    ]
)->middleware('participant.session');


Route::post(
    '/participants/{participant}/evaluation',

    [
        EvaluationController::class,
        'submit',
    ]
)->middleware('participant.session');


Route::get(
    '/spin/status',

    [
        SpinController::class,
        'status',
    ]
)->middleware('participant.session');


Route::post(
    '/spin',

    [
        SpinController::class,
        'spin',
    ]
)->middleware('participant.session');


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
)->middleware('participant.session');


Route::get(
    '/bingo-card',

    [
        BingoCardController::class,
        'show',
    ]
)->middleware('participant.session');

});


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
