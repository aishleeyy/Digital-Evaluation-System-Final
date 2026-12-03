<?php

namespace App\Http\Middleware;

use App\Models\Event;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class RecordOperation
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if (!$request->isMethod('GET') && !$request->isMethod('HEAD')
            && !$request->is('api/admin/system-archive-data')) {
            $eventId = $request->attributes->get('participant')?->event_id
                ?? Event::where('status', 'active')->value('id');

            $path = $request->path();
            $successful = $response->isSuccessful();

            $friendlyAction = match (true) {
                str_contains($path, 'system-launch/start') || str_contains($path, 'system-launch/launch') => 'Started the system operations',
                str_contains($path, 'system-launch/stop') => 'Stopped the system operations',
                str_contains($path, 'system-launch/resume') => 'Resumed the system operations',
                str_contains($path, 'system-launch/reopen') => 'Reopened the system operations',
                str_contains($path, 'system-archive-data') => 'Archived event activity data',
                str_contains($path, 'archives') && str_contains($path, 'restore') => 'Restored archived event data',
                str_contains($path, 'prizes') && str_contains($path, 'release') => 'Released prize to winner',
                str_contains($path, 'prizes') => 'Updated prize inventory',
                str_contains($path, 'booths') => 'Updated booth settings',
                str_contains($path, 'questions') => 'Updated evaluation survey',
                str_contains($path, 'event-days') => 'Updated Event Day schedule',
                str_contains($path, 'manual-cards') => 'Issued physical/manual card',
                str_contains($path, 'scan') => 'Scanned booth QR code',
                str_contains($path, 'spin') => 'Spun the prize wheel',
                str_contains($path, 'evaluate') => 'Submitted event evaluation',
                str_contains($path, 'register') || str_contains($path, 'participants') => 'Registered participant',
                str_contains($path, 'login') => 'Administrator logged in',
                str_contains($path, 'logout') => 'Administrator logged out',
                default => $successful ? 'Completed system operation' : 'System operation rejected',
            };

            if (!$successful) {
                $friendlyAction .= ' (Unsuccessful)';
            }

            // Clean metadata without passwords, sessions, or QR secrets.
            DB::table('activity_logs')->insert([
                'event_id' => $eventId,
                'actor_label' => app(\App\Services\ActivityActor::class)->label($request),
                'admin_id' => $request->user()?->is_admin ? $request->user()->id : null,
                'action' => $friendlyAction,
                'subject_type' => 'System Operation',
                'subject_id' => 0,
                'before' => null,
                'after' => json_encode([
                    'description' => $friendlyAction,
                    'status' => $successful ? 'Success' : 'Failed',
                    'method' => $request->method(),
                    'path' => $request->path(),
                    'http_status' => $response->getStatusCode(),
                ], JSON_THROW_ON_ERROR),
                'created_at' => now(),
            ]);
        }
        return $response;
    }
}
