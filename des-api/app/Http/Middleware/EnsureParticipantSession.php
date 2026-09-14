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

        if (! $participant || $token === '') {
            return $this->unauthorized();
        }

        $session = $participant->session;

        if (! $session || ! $session->is_active || ! hash_equals((string) $session->session_token, $token)) {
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

    private function unauthorized(): JsonResponse
    {
        return response()->json([
            'message' => 'Participant session is missing, expired, or does not match this participant.',
        ], 401);
    }
}
