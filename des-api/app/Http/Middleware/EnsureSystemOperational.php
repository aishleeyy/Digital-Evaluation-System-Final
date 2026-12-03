<?php

namespace App\Http\Middleware;

use App\Models\Event;
use App\Services\SystemLaunchService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureSystemOperational
{
    public function handle(Request $request, Closure $next): Response
    {
        // Runs before the shared-lock transaction: stopping takes an exclusive event lock.
        $event = Event::query()->where('status', 'active')->first() ?? Event::query()->first();
        if ($event) {
            app(SystemLaunchService::class)->closeExpiredDay($event);
        }

        if (!$request->isMethod('GET') && !$request->isMethod('HEAD')) {
            return \Illuminate\Support\Facades\DB::transaction(function () use ($request, $next) {
                // Concurrent participants share this lock; reset waits for in-flight operations.
                Event::query()->orderBy('id')->sharedLock()->get();
                return $this->operational($request, $next);
            }, 3); // Retry the entire operation if concurrent inventory writes deadlock.
        }
        return $this->operational($request, $next);
    }

    private function operational(Request $request, Closure $next): Response
    {
        $event = Event::query()
            ->where('status', 'active')
            ->first()
            ?? Event::query()->first();

        if (!$event) {
            return response()->json([
                'error' => 'SYSTEM_NOT_CONFIGURED',
                'message' => 'The event system has not been configured.',
            ], 503);
        }

        $status = $event->system_status
            ?? ($event->is_live
                ? Event::SYSTEM_LIVE
                : Event::SYSTEM_NOT_LIVE);

        if ($status !== Event::SYSTEM_LIVE) {
            return response()->json([
                'error' => $status === Event::SYSTEM_STOPPED
                    ? 'SYSTEM_STOPPED'
                    : 'SYSTEM_NOT_LIVE',
                'system_status' => $status,
                'message' => $status === Event::SYSTEM_STOPPED
                    ? 'The system has been stopped by the administrator. Participant operations are temporarily unavailable.'
                    : 'The system is not LIVE yet.',
            ], 403);
        }

        return $next($request);
    }
}
