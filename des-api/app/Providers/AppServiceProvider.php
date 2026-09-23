<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        foreach ([
            \App\Models\Event::class, \App\Models\EventDay::class,
            \App\Models\Booth::class, \App\Models\Prize::class,
            \App\Models\Participant::class, \App\Models\BingoCardBooth::class,
            \App\Models\Evaluation::class, \App\Models\EvaluationAnswer::class,
            \App\Models\EvaluationQuestion::class, \App\Models\GameSession::class,
            \App\Models\PrizeRelease::class, \App\Models\ManualCard::class,
            \App\Models\User::class,
        ] as $model) {
            $model::observe(\App\Observers\ActivityObserver::class);
        }

        RateLimiter::for('admin-login', function (Request $request) {
            $email = Str::lower(trim((string) $request->input('email', '')));

            return Limit::perMinute(5)->by($email.'|'.$request->ip());
        });
    }
}
