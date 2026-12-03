<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

// Redirect bootstrap cache to storage/framework/cache to prevent permission/antivirus blocks on bootstrap/cache
$_ENV['APP_PACKAGES_CACHE'] = $_ENV['APP_PACKAGES_CACHE'] ?? 'storage/framework/cache/packages.php';
$_ENV['APP_SERVICES_CACHE'] = $_ENV['APP_SERVICES_CACHE'] ?? 'storage/framework/cache/services.php';
$_ENV['APP_CONFIG_CACHE']   = $_ENV['APP_CONFIG_CACHE']   ?? 'storage/framework/cache/config.php';
$_ENV['APP_ROUTES_CACHE']   = $_ENV['APP_ROUTES_CACHE']   ?? 'storage/framework/cache/routes-v7.php';
$_ENV['APP_EVENTS_CACHE']   = $_ENV['APP_EVENTS_CACHE']   ?? 'storage/framework/cache/events.php';
putenv('APP_PACKAGES_CACHE='.$_ENV['APP_PACKAGES_CACHE']);
putenv('APP_SERVICES_CACHE='.$_ENV['APP_SERVICES_CACHE']);
putenv('APP_CONFIG_CACHE='.$_ENV['APP_CONFIG_CACHE']);
putenv('APP_ROUTES_CACHE='.$_ENV['APP_ROUTES_CACHE']);
putenv('APP_EVENTS_CACHE='.$_ENV['APP_EVENTS_CACHE']);

return Application::configure(
    basePath: dirname(__DIR__)
)
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )

    ->withMiddleware(
        function (Middleware $middleware): void {

            $middleware->alias([
                'system.operational' =>
                    \App\Http\Middleware\EnsureSystemOperational::class,
                'participant.session' =>
                    \App\Http\Middleware\EnsureParticipantSession::class,
            ]);

            /*
             * Trust the reverse proxy / Cloudflare
             * Tunnel so Laravel can read forwarded
             * client information instead of always
             * seeing 127.0.0.1.
             *
             * This is useful for your current
             * trycloudflare.com demo setup.
             */
            $middleware->trustProxies(
                at: '*',

                headers:
                    Request::HEADER_X_FORWARDED_FOR
                    |
                    Request::HEADER_X_FORWARDED_HOST
                    |
                    Request::HEADER_X_FORWARDED_PORT
                    |
                    Request::HEADER_X_FORWARDED_PROTO
                    |
                    Request::HEADER_X_FORWARDED_PREFIX
            );
        }
    )

    ->withExceptions(
        function (Exceptions $exceptions): void {

            $exceptions->shouldRenderJsonWhen(
                fn (Request $request) =>
                    $request->is('api/*'),
            );
        }
    )

    ->create();
