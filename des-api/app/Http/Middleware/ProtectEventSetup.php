<?php

namespace App\Http\Middleware;

use App\Models\Event;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class ProtectEventSetup
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user()?->is_admin, 403, 'Administrator access is required.');
        if ($request->isMethod('GET') || $request->isMethod('HEAD') || $request->is('api/admin/system-archive-data')) {
            return $next($request);
        }

        // Share the event lock with launch/stop so setup cannot change during launch.
        return DB::transaction(function () use ($request, $next) {
            $events = Event::query()->orderBy('id')->lockForUpdate()->get();
            $setupRoute = !$this->allowedWhileLive($request) && ($request->is(
                'api/admin/booths', 'api/admin/booths/*',
                'api/admin/prizes', 'api/admin/prizes/*',
                'api/admin/events', 'api/admin/events/*',
                'api/admin/evaluation-questions', 'api/admin/evaluation-questions/*'
            ) || ($request->isMethod('DELETE') && $request->is('api/admin/event-days/*')));
            $locked = $events->contains(fn (Event $event) =>
                ($event->system_status ?? ($event->is_live ? Event::SYSTEM_LIVE : Event::SYSTEM_NOT_LIVE)) === Event::SYSTEM_LIVE
            );
            if ($setupRoute && $locked) {
                return response()->json([
                    'error' => 'EVENT_SETUP_LOCKED',
                    'message' => 'Event setup is locked while the system is LIVE. Stop the system to edit the setup.',
                ], 409);
            }
            return $next($request);
        });
    }

    /** Prizes can be added and edited, and booths switched on/off, mid-event; removals stay locked. */
    private function allowedWhileLive(Request $request): bool
    {
        return ($request->isMethod('PATCH') && $request->is('api/admin/booths/*/status'))
            || ($request->isMethod('PUT') && $request->is('api/admin/prizes/*'))
            || ($request->isMethod('POST') && $request->is('api/admin/prizes'));
    }
}
