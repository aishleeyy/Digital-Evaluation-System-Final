<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\GameSession;
use App\Models\Prize;
use App\Models\PrizeRelease;
use App\Models\EventDay;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PrizeCatalogController extends Controller
{
    public function archived(Request $request): JsonResponse
    {
        $eventId = (int) $request->query('event_id', 1);
        $eventDayId = (int) $request->query('event_day_id', 0);

        $archives = DB::table('event_data_archives')
            ->where('source_table', 'prizes')
            ->whereNull('restored_at')
            ->whereNull('batch_id')
            ->orderByDesc('id')
            ->get()
            ->map(function ($row) {
                $data = json_decode($row->record_data, true) ?: [];
                return [
                    'archive_id' => $row->id,
                    'id' => $row->source_id,
                    'event_id' => $data['event_id'] ?? null,
                    'event_day_id' => $data['event_day_id'] ?? null,
                    'name' => $data['name'] ?? 'Unknown prize',
                    'description' => $data['description'] ?? '',
                    'initial_inventory' => $data['initial_inventory'] ?? 0,
                    'current_inventory' => $data['current_inventory'] ?? 0,
                    'value_tier' => $data['value_tier'] ?? 'Consolation',
                    'type' => $data['type'] ?? 'actual',
                    'archived_at' => $row->archived_at,
                ];
            })
            ->filter(function ($item) use ($eventId, $eventDayId) {
                if ($eventId && $item['event_id'] && (int) $item['event_id'] !== $eventId) {
                    return false;
                }
                if ($eventDayId && $item['event_day_id'] && (int) $item['event_day_id'] !== $eventDayId) {
                    return false;
                }
                return true;
            })
            ->values();

        return response()->json($archives);
    }

    public function winners(Request $request): JsonResponse
    {
        $eventId = (int) $request->query('event_id')
            ?: (int) (Event::where('status', 'active')->value('id') ?? 0);
        $eventDayId = (int) $request->query('event_day_id', 0);

        $sessions = GameSession::query()
            ->with(['participant.registeredEventDay', 'prize'])
            ->where('wheel_spun', true)
            ->whereHas('participant', fn ($query) => $query->where('event_id', $eventId)
                ->when($eventDayId, fn ($dayQuery) => $dayQuery->where('registered_event_day_id', $eventDayId)))
            ->whereHas('prize', fn ($query) => $query->where('type', Prize::TYPE_ACTUAL))
            ->orderByDesc('spun_at')
            ->orderByDesc('id')
            ->get();

        $releases = PrizeRelease::query()
            ->where('event_id', $eventId)
            ->whereIn('participant_id', $sessions->pluck('participant_id'))
            ->get()
            ->keyBy('participant_id');

        return response()->json($sessions->map(function (GameSession $session) use ($releases) {
            $participant = $session->participant;
            $release = $releases->get($session->participant_id);

            return [
                'id' => $session->id,
                'participant_code' => $participant?->participant_code ?? '',
                'participant_name' => $participant?->name,
                'prize_name' => $session->prize?->name ?? 'Unknown prize',
                'event_day' => $participant?->registeredEventDay
                    ? 'Day '.$participant->registeredEventDay->day_number
                    : '',
                'won_at' => $session->spun_at?->toIso8601String(),
                'claim_status' => $release?->status === PrizeRelease::STATUS_RELEASED
                    || $session->claim_status === 'CLAIMED'
                        ? 'CLAIMED'
                        : 'WON',
            ];
        })->values());
    }

    public function index(Request $request): JsonResponse
    {
        $eventId = (int) $request->query('event_id', 1);
        $eventDayId = (int) $request->query('event_day_id', 0);
        $prizes = Prize::query()
            ->where('event_id', $eventId)
            ->when($eventDayId, fn ($query) => $query->where('event_day_id', $eventDayId))
            ->withCount(['gameSessions as claimed' => fn ($query) => $query->where('wheel_spun', true)])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $probabilities = app(\App\Services\PrizeInventory::class)->probabilities($prizes);

        return response()->json(
            $prizes->map(fn (Prize $prize) => [
                'id' => $prize->id,
                'event_id' => $prize->event_id,
                'event_day_id' => $prize->event_day_id,
                'name' => $prize->name,
                'description' => $prize->description,
                'type' => $prize->isThankYouResult()
                    ? Prize::TYPE_THANK_YOU
                    : $prize->type,
                'initial_inventory' => $prize->initial_inventory,
                'current_inventory' => $prize->current_inventory,
                'is_unlimited' => $prize->is_unlimited,
                'probability_weight' => $prize->probability_weight,
                'value_tier' => $prize->value_tier,
                'probability_percent' => $probabilities[$prize->id] ?? 0,
                'is_active' => $prize->is_active,
                'sort_order' => $prize->sort_order,
                'available' => app(\App\Services\PrizeInventory::class)->tickets($prize) > 0,
                'claimed' => $prize->claimed,
            ])->values()
        );
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->prizeData($request);
        $prize = DB::transaction(function () use ($data) {
            EventDay::whereKey($data['event_day_id'])->lockForUpdate()->firstOrFail();
            $this->assertDayEditable((int) $data['event_day_id']);
            return Prize::create($data);
        }, 5);

        return response()->json($prize, 201);
    }

    public function update(Request $request, Prize $prize): JsonResponse
    {
        $this->assertDayEditable((int) $prize->event_day_id);
        $expected = $request->validate([
            'expected_current_inventory' => ['nullable', 'integer', 'min:0'],
        ])['expected_current_inventory'] ?? null;

        // Spins decrement inventory under the same row lock, so an edit cannot overwrite a concurrent win.
        $updated = DB::transaction(function () use ($request, $prize, $expected) {
            EventDay::whereIn('id', [$prize->event_day_id, (int) $request->input('event_day_id')])->orderBy('id')->lockForUpdate()->get();
            $locked = Prize::query()->lockForUpdate()->findOrFail($prize->id);
            $data = $this->prizeData($request, $locked);
            $this->assertDayEditable((int) $data['event_day_id']);

            if ($expected !== null && (int) $expected !== $locked->current_inventory) {
                if ((int) $data['current_inventory'] !== (int) $expected) {
                    abort(response()->json([
                        'error' => 'PRIZE_INVENTORY_CHANGED',
                        'message' => "Remaining stock changed to {$locked->current_inventory} while you were editing because participants won this prize. Review the remaining quantity and save again.",
                        'prize' => $locked,
                    ], 409));
                }
                $data['current_inventory'] = $locked->current_inventory;
                if ($data['current_inventory'] > $data['initial_inventory']) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['initial_inventory' => 'Initial quantity cannot be lower than the remaining stock.']);
                }
            }

            $locked->update($data);

            return $locked;
        }, 5);

        return response()->json($updated->fresh());
    }

    public function destroy(Prize $prize): JsonResponse
    {
        return DB::transaction(function () use ($prize) {
            EventDay::whereKey($prize->event_day_id)->lockForUpdate()->firstOrFail();
            $prize = Prize::whereKey($prize->id)->lockForUpdate()->firstOrFail();
            $this->assertDayEditable((int) $prize->event_day_id);
            if ($prize->gameSessions()->exists() || DB::table('prize_draws')->where('prize_id', $prize->id)->exists()) {
                $prize->update(['is_active' => false]);
                return response()->json([
                    'message' => 'Prize has existing spin results, so it was deactivated to preserve history.',
                    'prize' => $prize->fresh(),
                ]);
            }
            app(\App\Services\EventDataArchive::class)->archiveModel($prize, 'prize_removed');
            $prize->delete();
            return response()->json(['success' => true, 'message' => "Prize '{$prize->name}' was archived."]);
        }, 5);
    }

    private function assertDayEditable(int $eventDayId): void
    {
        $day = EventDay::findOrFail($eventDayId);
        $dateHasPassed = $day->getRawOriginal('event_date') < now('Asia/Manila')->toDateString();
        if ($day->status === EventDay::STATUS_ARCHIVED || $dateHasPassed) {
            abort(response()->json(['message' => 'This Event Day is archived or its scheduled date has passed. Prize inventory is read-only.'], 409));
        }
    }

    private function prizeData(Request $request, ?Prize $existing = null): array
    {
        $data = $request->validate([
            'event_id' => ['required', 'exists:events,id'],
            'event_day_id' => ['required', 'exists:event_days,id'],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            'type' => ['required', Rule::in([Prize::TYPE_ACTUAL, Prize::TYPE_THANK_YOU])],
            'initial_inventory' => ['required', 'integer', 'min:0', 'max:1000000'],
            'current_inventory' => ['nullable', 'integer', 'min:0'],
            'is_unlimited' => ['sometimes', 'boolean', 'declined'],
            'value_tier' => ['sometimes', Rule::in(['Grand Prize', 'High Value', 'Medium Value', 'Low Value', 'Consolation', 'No Prize'])],
            'probability_weight' => ['sometimes', 'integer', 'min:1', 'max:1000000'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);

        $data['is_unlimited'] = false;
        $eventDay = \App\Models\EventDay::find($data['event_day_id']);
        if (!$eventDay || (int) $eventDay->event_id !== (int) $data['event_id']) {
            throw \Illuminate\Validation\ValidationException::withMessages(['event_day_id' => 'Choose a day that belongs to this event.']);
        }
        $defaults = \App\Services\PrizeInventory::defaults($data['name'], $data['type']);
        $data['probability_weight'] = $data['probability_weight'] ?? $existing?->probability_weight ?? $defaults['probability_weight'];
        $data['value_tier'] = $data['value_tier'] ?? $existing?->value_tier ?? $defaults['value_tier'];
        $data['is_active'] = (bool) ($data['is_active'] ?? true);
        $data['sort_order'] = (int) ($data['sort_order']
            ?? $existing?->sort_order
            ?? (Prize::where('event_id', $data['event_id'])
                ->where('event_day_id', $data['event_day_id'])
                ->max('sort_order') + 1));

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
