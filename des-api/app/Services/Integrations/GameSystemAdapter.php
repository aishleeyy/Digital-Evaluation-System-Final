<?php

namespace App\Services\Integrations;

use App\Models\Participant;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * The Game system (whack-a-mole / prize wheel) is a SEPARATE product from this DES system.
 * This adapter is the only place that talks to it. If GAME_SYSTEM_API_URL is not configured,
 * every call returns connected => false and the Admin Dashboard must show "Not Connected" --
 * this class must never invent or hardcode fake results.
 */
class GameSystemAdapter
{
    private ?string $baseUrl;
    private ?string $apiKey;

    public function __construct()
    {
        $this->baseUrl = config('services.game_system.url') ?: null;
        $this->apiKey = config('services.game_system.key') ?: null;
    }

    public function isConfigured(): bool
    {
        return !empty($this->baseUrl);
    }

    /**
     * Returns a normalized result shape:
     * ['connected' => bool, 'status' => string|null, 'prize_name' => string|null,
     *  'external_reference' => string|null, 'raw' => array|null, 'error' => string|null]
     */
    public function getResultForParticipant(Participant $participant): array
    {
        if (!$this->isConfigured()) {
            return $this->notConnected();
        }

        try {
            $response = Http::withToken($this->apiKey)
                ->timeout(5)
                ->get(rtrim($this->baseUrl, '/') . '/participants/' . $participant->participant_code . '/result');

            if (!$response->successful()) {
                return $this->notConnected('Game system responded with HTTP ' . $response->status());
            }

            $data = $response->json();

            return [
                'connected' => true,
                'status' => $data['status'] ?? null,
                'prize_name' => $data['prize_name'] ?? null,
                'external_reference' => $data['reference'] ?? $data['id'] ?? null,
                'raw' => $data,
                'error' => null,
            ];
        } catch (\Throwable $e) {
            Log::warning('GameSystemAdapter request failed: ' . $e->getMessage());

            return $this->notConnected('Game system integration unreachable.');
        }
    }

    private function notConnected(?string $error = null): array
    {
        return [
            'connected' => false,
            'status' => null,
            'prize_name' => null,
            'external_reference' => null,
            'raw' => null,
            'error' => $error,
        ];
    }
}
