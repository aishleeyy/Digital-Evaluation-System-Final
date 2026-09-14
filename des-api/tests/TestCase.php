<?php

namespace Tests;

use App\Models\Participant;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Str;

abstract class TestCase extends BaseTestCase
{
    protected function participantSessionHeaders(Participant $participant): array
    {
        $session = $participant->session()->firstOrCreate([], [
            'session_token' => Str::random(64),
            'is_active' => true,
            'last_active_at' => now(),
        ]);

        return ['X-Participant-Session' => $session->session_token];
    }

    /**
     * Production uses cached configuration for speed. PHPUnit must never load
     * that cache, otherwise DB_DATABASE=:memory: is ignored and tests can touch
     * the live event database.
     */
    public function createApplication()
    {
        $testCacheDirectory = sys_get_temp_dir().'/rstw-phpunit-cache';

        $overrides = [
            'APP_CONFIG_CACHE' => $testCacheDirectory.'/config.php',
            'APP_ROUTES_CACHE' => $testCacheDirectory.'/routes.php',
            'APP_EVENTS_CACHE' => $testCacheDirectory.'/events.php',
        ];

        foreach ($overrides as $key => $value) {
            putenv("{$key}={$value}");
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }

        return parent::createApplication();
    }
}
