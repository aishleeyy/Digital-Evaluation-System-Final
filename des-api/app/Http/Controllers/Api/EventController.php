<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booth;
use App\Models\Event;
use App\Services\EventDayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class EventController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(
            Event::orderByDesc('created_at')->get()
        );
    }

    public function getAvailability(EventDayService $eventDayService): JsonResponse
    {
        $event = Event::where('status', 'active')->first() ?? Event::first();
        if (!$event) {
            return response()->json([
                'is_available' => false,
                'reason' => 'no_event',
                'message' => 'The event has not been created yet.',
            ]);
        }

        return response()->json($eventDayService->getAvailabilityStatus($event));
    }

    public function getSettings(EventDayService $eventDayService): JsonResponse
    {
        $event = Event::where('status', 'active')->first() ?? Event::first();
        if (!$event) {
            return response()->json([
                'name' => '',
                'venue' => '',
                'booth_requirement_mode' => Event::MODE_FIXED_QUOTAS,
                'quota_centerpiece' => 0,
                'quota_big_four' => 0,
                'quota_confirmed' => 0,
                'quota_wildcard' => 0,
                'total_required_booths' => 0,
                'centerpiece_always_included' => false,
                'required_booth_ids' => [],
                'setup_locked' => false,
                'system_status' => Event::SYSTEM_NOT_LIVE,
                'is_available' => false,
            ]);
        }

        $payload = $this->settingsPayload($event);
        $payload['availability'] = $eventDayService->getAvailabilityStatus($event);
        return response()->json($payload);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $event = Event::where('status', 'active')->first() ?? Event::first();
        if (!$event) {
            $event = Event::create([
                'name'       => 'DOST RSTW 2026',
                'start_date' => now(),
                'end_date'   => now()->addDays(2),
                'status'     => 'active',
            ])->fresh();
        }

        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:255'],
            'venue' => ['nullable', 'string', 'max:255'],
            'booth_requirement_mode' => ['nullable', Rule::in([Event::MODE_FIXED_QUOTAS, Event::MODE_FLEXIBLE_SELECTION])],
            'centerpiece_always_included' => 'nullable|boolean',
            'quota_centerpiece'     => 'nullable|integer|min:0',
            'quota_big_four'        => 'nullable|integer|min:0',
            'quota_confirmed'       => 'nullable|integer|min:0',
            'quota_wildcard'        => 'nullable|integer|min:0',
            'total_required_booths' => 'nullable|integer|min:1',
            // Flexible mode: exact array of booth IDs the admin has checked as required.
            'required_booth_ids'    => 'nullable|array',
            'required_booth_ids.*' => ['integer', Rule::exists('booths', 'id')->where('event_id', $event->id)->whereNull('deleted_at')],
        ]);

        $quotaCenterpiece = (int) ($data['quota_centerpiece'] ?? $event->quota_centerpiece ?? 1);
        $quotaBigFour = (int) ($data['quota_big_four'] ?? $event->quota_big_four ?? 3);
        $quotaConfirmed = (int) ($data['quota_confirmed'] ?? $event->quota_confirmed ?? 3);
        $quotaWildcard = (int) ($data['quota_wildcard'] ?? $event->quota_wildcard ?? 3);
        $totalRequired = (int) ($data['total_required_booths'] ?? ($quotaCenterpiece + $quotaBigFour + $quotaConfirmed + $quotaWildcard));

        $event->update([
            'name' => $data['name'] ?? $event->name,
            'venue' => $data['venue'] ?? $event->venue,
            'booth_requirement_mode'        => $data['booth_requirement_mode'] ?? $event->booth_requirement_mode,
            'centerpiece_always_included'   => $data['centerpiece_always_included'] ?? $event->centerpiece_always_included,
            'quota_centerpiece'             => $quotaCenterpiece,
            'quota_big_four'                => $quotaBigFour,
            'quota_confirmed'               => $quotaConfirmed,
            'quota_wildcard'                => $quotaWildcard,
            'total_required_booths'         => $totalRequired,
            'minimum_required_booth_visits' => $totalRequired,
        ]);

        // Flexible Booth Selection mode: replace the exact required-booth set wholesale.
        if (array_key_exists('required_booth_ids', $data)) {
            $event->requiredBooths()->sync($data['required_booth_ids'] ?? []);
        }

        return response()->json([
            'success' => true,
            'message' => 'Settings updated successfully.',
            'settings' => $this->settingsPayload($event->fresh()),
        ]);
    }

    public function show(Event $event): JsonResponse
    {
        return response()->json($event);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name'                          => ['required', 'string', 'max:255'],
            'venue'                         => ['nullable', 'string', 'max:255'],
            'start_date'                    => ['required', 'date'],
            'end_date'                      => ['required', 'date', 'after_or_equal:start_date'],
            'minimum_required_booth_visits' => ['nullable', 'integer', 'min:1'],
            'booth_requirement_mode'        => ['nullable', Rule::in([Event::MODE_FIXED_QUOTAS, Event::MODE_FLEXIBLE_SELECTION])],
            'quota_centerpiece'             => ['nullable', 'integer', 'min:0'],
            'quota_big_four'                => ['nullable', 'integer', 'min:0'],
            'quota_confirmed'               => ['nullable', 'integer', 'min:0'],
            'quota_wildcard'                => ['nullable', 'integer', 'min:0'],
            'total_required_booths'         => ['nullable', 'integer', 'min:1'],
        ]);

        $event = Event::create($data + ['status' => 'draft']);

        return response()->json($event, 201);
    }

    public function update(Request $request, Event $event): JsonResponse
    {
        $data = $request->validate([
            'name'                          => ['sometimes', 'required', 'string', 'max:255'],
            'venue'                         => ['nullable', 'string', 'max:255'],
            'start_date'                    => ['sometimes', 'required', 'date'],
            'end_date'                      => ['sometimes', 'required', 'date', 'after_or_equal:start_date'],
            'minimum_required_booth_visits' => ['nullable', 'integer', 'min:1'],
            'booth_requirement_mode'        => ['nullable', Rule::in([Event::MODE_FIXED_QUOTAS, Event::MODE_FLEXIBLE_SELECTION])],
            'quota_centerpiece'             => ['nullable', 'integer', 'min:0'],
            'quota_big_four'                => ['nullable', 'integer', 'min:0'],
            'quota_confirmed'               => ['nullable', 'integer', 'min:0'],
            'quota_wildcard'                => ['nullable', 'integer', 'min:0'],
            'total_required_booths'         => ['nullable', 'integer', 'min:1'],
        ]);

        $event->update($data);

        return response()->json($event);
    }

    public function destroy(Event $event): JsonResponse
    {
        return response()->json([
            'message' => 'Events are retained as historical records. Disable the event to remove it from active use.',
        ], 409);
    }

    public function activate(Event $event): JsonResponse
    {
        Event::where('id', '!=', $event->id)
            ->where('status', 'active')
            ->update(['status' => 'disabled']);

        $event->update(['status' => 'active']);

        return response()->json($event);
    }

    public function disable(Event $event): JsonResponse
    {
        $event->update(['status' => 'disabled']);

        return response()->json($event);
    }

    /**
     * All active/eligible booths for this event, flagged with whether they're currently part of
     * the Flexible Booth Selection required set -- what the Admin "check the exact booths" UI
     * (req #14) renders against.
     */
    public function requiredBoothOptions(Request $request): JsonResponse
    {
        $event = Event::where('status', 'active')->first() ?? Event::firstOrFail();
        $requiredIds = $event->requiredBooths()->pluck('booths.id')->all();

        $booths = Booth::where('event_id', $event->id)->where('status', 'active')->orderBy('sort_order')->get();

        return response()->json($booths->map(fn ($b) => [
            'id' => $b->id,
            'booth_name' => $b->booth_name,
            'category' => $b->category,
            'zone' => $b->zone,
            'required' => in_array($b->id, $requiredIds, true),
        ]));
    }

    private function settingsPayload(Event $event): array
    {
        return [
            'id'                             => $event->id,
            'setup_locked' => Event::where('system_status', Event::SYSTEM_LIVE)->orWhere(fn ($query) => $query->whereNull('system_status')->where('is_live', true))->exists(),
            'name'                           => $event->name,
            'venue'                          => $event->venue,
            'status'                         => $event->status,
            'booth_requirement_mode'         => $event->booth_requirement_mode ?? Event::MODE_FIXED_QUOTAS,
            'centerpiece_always_included'    => (bool) ($event->centerpiece_always_included ?? true),
            'minimum_required_booth_visits'  => $event->minimum_required_booth_visits ?? 10,
            'quota_centerpiece'              => $event->quota_centerpiece ?? 1,
            'quota_big_four'                 => $event->quota_big_four ?? 3,
            'quota_confirmed'                => $event->quota_confirmed ?? 3,
            'quota_wildcard'                 => $event->quota_wildcard ?? 3,
            'total_required_booths'          => $event->total_required_booths ?? 10,
            'required_booth_ids'             => $event->requiredBooths()->pluck('booths.id'),
        ];
    }
}
