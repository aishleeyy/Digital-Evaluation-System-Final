<?php

namespace App\Http\Middleware;

use App\Models\GameSession;
use App\Models\Participant;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureParticipantSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = trim((string) $request->header('X-Participant-Session', ''));
        $participant = $this->participantFor($request);

        if (! $participant) {
            return $this->unauthorized();
        }

        $session = $participant->session;
        $tokenMatches = $session
            && $token !== ''
            && hash_equals((string) $session->session_token, $token);
        $spinCodeAuthorizesSession = $this->spinCodeAuthorizesSession($request, $participant);

        if (! $session || ! $session->is_active || (! $tokenMatches && ! $spinCodeAuthorizesSession)) {
            return $this->unauthorized();
        }

        $request->attributes->set('participant', $participant);

        return $next($request);
    }

    private function participantFor(Request $request): ?Participant
    {
        $routeParticipant = $request->route('participant');

        if ($routeParticipant instanceof Participant) {
            return $routeParticipant;
        }

        if ($request->is('api/spin/status', 'api/spin')) {
            $spinCode = strtoupper(trim((string) $request->input('code', $request->query('code', ''))));
            return $spinCode !== ''
                ? GameSession::query()->with('participant')->where('prize_code', $spinCode)->first()?->participant
                : null;
        }

        if (is_numeric($routeParticipant)) {
            return Participant::find((int) $routeParticipant);
        }

        $participantId = $request->input('participant_id', $request->query('participant_id'));

        if (is_numeric($participantId)) {
            return Participant::find((int) $participantId);
        }

        $code = strtoupper(trim((string) $request->input('code', $request->query('code', ''))));

        if ($code !== '') {
            return GameSession::query()->with('participant')->where('prize_code', $code)->first()?->participant;
        }

        return null;
    }

    /** A unique evaluation spin code may resume its own active wheel session. */
    private function spinCodeAuthorizesSession(Request $request, Participant $participant): bool
    {
        if (! $request->is('api/spin/status', 'api/spin')) {
            return false;
        }

        $code = strtoupper(trim((string) $request->input('code', $request->query('code', ''))));
        if ($code === '') {
            return false;
        }

        return GameSession::query()
            ->where('participant_id', $participant->id)
            ->where('prize_code', $code)
            ->whereNotNull('evaluation_id')
            ->exists();
    }

    private function unauthorized(): JsonResponse
    {
        return response()->json([
            'message' => 'Participant session is missing, expired, or does not match this participant.',
        ], 401);
    }
}
