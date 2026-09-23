<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Prize;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PrizeCatalogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $eventId = (int) $request->query('event_id', 1);
        $prizes = Prize::query()
            ->where('event_id', $eventId)
            ->withCount(['gameSessions as claimed' => fn ($query) => $query->where('wheel_spun', true)])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $totalInventory = $prizes
            ->filter(fn (Prize $prize) => $prize->isAvailable())
            ->sum('current_inventory');

        return response()->json(
            $prizes->map(fn (Prize $prize) => [
                'id' => $prize->id,
                'event_id' => $prize->event_id,
                'name' => $prize->name,
                'description' => $prize->description,
                'type' => $prize->isThankYouResult()
                    ? Prize::TYPE_THANK_YOU
                    : $prize->type,
                'initial_inventory' => $prize->initial_inventory,
                'current_inventory' => $prize->current_inventory,
                'is_unlimited' => $prize->is_unlimited,
                'probability_weight' => $prize->probability_weight,
                'probability_percent' => app(\App\Services\PrizeInventory::class)->percentage($prize, $totalInventory),
                'is_active' => $prize->is_active,
                'sort_order' => $prize->sort_order,
                'available' => $prize->isAvailable(),
                'claimed' => $prize->claimed,
            ])->values()
        );
    }

    public function store(Request $request): JsonResponse
    {
        $prize = Prize::create($this->prizeData($request));

        return response()->json($prize, 201);
    }

    public function update(Request $request, Prize $prize): JsonResponse
    {
        $prize->update($this->prizeData($request, $prize));

        return response()->json($prize->fresh());
    }

    public function destroy(Prize $prize): JsonResponse
    {
        if ($prize->gameSessions()->exists()) {
            $prize->update(['is_active' => false]);

            return response()->json([
                'message' => 'Prize has existing spin results, so it was deactivated instead of deleted.',
                'prize' => $prize->fresh(),
            ]);
        }

        $prize->delete();

        return response()->json(['success' => true]);
    }

    private function prizeData(Request $request, ?Prize $existing = null): array
    {
        $data = $request->validate([
            'event_id' => ['required', 'exists:events,id'],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            'type' => ['required', Rule::in([Prize::TYPE_ACTUAL, Prize::TYPE_THANK_YOU])],
            'initial_inventory' => ['required', 'integer', 'min:0'],
            'current_inventory' => ['nullable', 'integer', 'min:0'],
            'is_unlimited' => ['sometimes', 'boolean', 'declined'],
            'probability_weight' => ['sometimes', 'integer', 'min:1', 'max:1000000'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);

        $data['is_unlimited'] = false;
        $data['probability_weight'] = 1;
        $data['is_active'] = (bool) ($data['is_active'] ?? true);
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);

        $normalizedName = strtolower(
            trim(
                (string) preg_replace(
                    '/[^a-z]+/i',
                    ' ',
                    $data['name']
                )
            )
        );

        if ($normalizedName === 'thank you') {
            $data['type'] = Prize::TYPE_THANK_YOU;
        }

        if (!array_key_exists('current_inventory', $data) || $data['current_inventory'] === null) {
            $data['current_inventory'] = $existing?->current_inventory ?? $data['initial_inventory'];
        }

        if ($existing && (int) $data['event_id'] !== (int) $existing->event_id) {
            throw \Illuminate\Validation\ValidationException::withMessages(['event_id' => 'A prize cannot be moved to another event.']);
        }
        if ($data['current_inventory'] > $data['initial_inventory']) {
            throw \Illuminate\Validation\ValidationException::withMessages(['current_inventory' => 'Remaining quantity cannot exceed the initial quantity.']);
        }

        return $data;
    }
}
