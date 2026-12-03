<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Services\EventDataArchive;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class SystemArchiveDataController extends Controller
{
    public function __invoke(Request $request, EventDataArchive $archive)
    {
        abort_unless($request->user()?->is_admin, 403);
        $data = $request->validate([
            'password' => ['required', 'string'],
            'confirmation' => ['required', 'in:ARCHIVE EVENT DATA'],
        ]);
        if (!Hash::check($data['password'], $request->user()->password)) {
            throw ValidationException::withMessages(['password' => 'The admin password is incorrect.']);
        }

        $result = DB::transaction(function () use ($archive) {
            $events = Event::query()->orderBy('id')->lockForUpdate()->get();
            if ($events->contains(fn (Event $event) =>
                ($event->system_status ?? ($event->is_live ? Event::SYSTEM_LIVE : Event::SYSTEM_NOT_LIVE)) === Event::SYSTEM_LIVE
            )) {
                throw ValidationException::withMessages(['event' => 'Stop the live system before archiving event data.']);
            }

            $result = $archive->archiveEventActivity();

            DB::table('prizes')->update(['current_inventory' => DB::raw('initial_inventory'), 'is_unlimited' => false]);
            DB::table('rewards')->update(['redeemed' => 0]);
            DB::table('events')->update([
                'is_live' => false, 'system_status' => Event::SYSTEM_NOT_LIVE,
                'launched_at' => null, 'launched_by' => null,
                'stopped_at' => null, 'stopped_by' => null, 'stopped_event_day_id' => null,
                'shutdown_batch_id' => null, 'reopened_at' => null, 'reopened_by' => null,
            ]);
            DB::table('system_state')->updateOrInsert(['key' => 'setup_reset'], ['value' => 'true']);

            return $result;
        });

        return response()->json([
            'message' => 'Event activity was archived and removed from the active view. Admins and event setup were kept, prize quantities were restored to their initial values, and the next launch starts again at Day 1. Archived records can be viewed or restored from Archived Records.',
            'batch_id' => $result['batch_id'],
            'archived' => $result['archived'],
        ]);
    }
}
