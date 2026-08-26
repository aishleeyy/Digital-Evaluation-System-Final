<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\EventDay;
use App\Services\EventDayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EventDayController extends Controller
{
    public function __construct(
        private EventDayService $eventDayService
    ) {
    }

    /**
     * Return existing event days.
     *
     * Empty array [] is valid and must remain empty.
     */
    public function index(Request $request): JsonResponse
    {
        $eventId = (int) $request->query('event_id')
            ?: (
                Event::where('status', 'active')->value('id')
                ?? Event::first()?->id
            );

        $event = Event::findOrFail($eventId);

        return response()->json(
            $this->eventDayService->listDays($event)
        );
    }

    /**
     * Add a new event date.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'event_id' => [
                'required',
                'integer',
                'exists:events,id',
            ],

            'event_date' => [
                'required',
                'date',
            ],
        ]);

        $event = Event::findOrFail(
            (int) $data['event_id']
        );

        $days = $this->eventDayService->addDay(
            $event,
            $data['event_date']
        );

        return response()->json(
            $days,
            201
        );
    }

    /**
     * Permanently delete an event day.
     */
    public function destroy(EventDay $eventDay): JsonResponse
    {
        $days = $this->eventDayService->deleteDay(
            $eventDay
        );

        return response()->json([
            'message' => 'Event day deleted successfully.',
            'event_days' => $days,
        ]);
    }

    /**
     * Open a day.
     */
    public function open(EventDay $eventDay): JsonResponse
    {
        return response()->json(
            $this->eventDayService->openDay($eventDay)
        );
    }

    /**
     * Close a day.
     */
    public function close(EventDay $eventDay): JsonResponse
    {
        return response()->json(
            $this->eventDayService->closeDay($eventDay)
        );
    }

    /**
     * Archive a day.
     */
    public function archive(EventDay $eventDay): JsonResponse
    {
        return response()->json(
            $this->eventDayService->archiveDay($eventDay)
        );
    }
}