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
            && !$request->is('api/admin/system-reset')) {
            $eventId = Event::where('status', 'active')->value('id');
            // Only metadata, never request bodies, passwords, sessions, or QR secrets.
            DB::table('activity_logs')->insert([
                'event_id' => $eventId,
                'admin_id' => $request->user()?->is_admin ? $request->user()->id : null,
                'action' => $response->isSuccessful() ? 'operation_completed' : 'operation_rejected',
                'subject_type' => 'API', 'subject_id' => 0,
                'before' => null,
                'after' => json_encode(['method' => $request->method(), 'path' => $request->path(), 'status' => $response->getStatusCode()], JSON_THROW_ON_ERROR),
                'created_at' => now(),
            ]);
        }
        return $response;
    }
}
