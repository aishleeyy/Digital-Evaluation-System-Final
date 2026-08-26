<?php

namespace App\Services\Integrations;

use App\Models\EventDay;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * The Evaluation system is a SEPARATE product from this DES system. This adapter is the only
 * place that talks to it. If EVALUATION_SYSTEM_API_URL is not configured, every call returns
 * connected => false and the Admin Dashboard must show "Not Connected" -- never fake data.
 *
 * Supports optional event_day filtering so Day 1/Day 2/Day 3 evaluation data is never merged
 * (see req #25). If the external API doesn't yet support day filtering, pass the params anyway --
 * this adapter is the seam where that capability gets added later without touching callers.
 */
class EvaluationSystemAdapter
{
    private ?string $baseUrl;
    private ?string $apiKey;

    public function __construct()
    {
        $this->baseUrl = config('services.evaluation_system.url') ?: null;
        $this->apiKey = config('services.evaluation_system.key') ?: null;
    }

    public function isConfigured(): bool
    {
        return !empty($this->baseUrl);
    }

    public function getSummary(int $eventId, ?EventDay $eventDay = null): array
    {
        if (!$this->isConfigured()) {
            return $this->notConnected();
        }

        try {
            $response = Http::withToken($this->apiKey)
                ->timeout(5)
                ->get(rtrim($this->baseUrl, '/') . '/summary', array_filter([
                    'event_id' => $eventId,
                    'event_day_id' => $eventDay?->id,
                    'day_number' => $eventDay?->day_number,
                ]));

            if (!$response->successful()) {
                return $this->notConnected('Evaluation system responded with HTTP ' . $response->status());
            }

            $data = $response->json();

            return [
                'connected' => true,
                'count' => $data['count'] ?? null,
                'average_rating' => $data['average_rating'] ?? null,
                'raw' => $data,
                'error' => null,
            ];
        } catch (\Throwable $e) {
            Log::warning('EvaluationSystemAdapter request failed: ' . $e->getMessage());

            return $this->notConnected('Evaluation system integration unreachable.');
        }
    }

    private function notConnected(?string $error = null): array
    {
        return [
            'connected' => false,
            'count' => null,
            'average_rating' => null,
            'raw' => null,
            'error' => $error,
        ];
    }
}
