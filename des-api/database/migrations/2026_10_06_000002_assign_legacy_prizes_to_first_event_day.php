<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        foreach (DB::table('events')->pluck('id') as $eventId) {
            // Legacy shared inventory cannot be reconstructed as a past-day
            // snapshot. Assign it to the current/future day only; never label
            // it as archived historical inventory.
            $dayId = DB::table('event_days')->where('event_id', $eventId)
                ->whereIn('status', ['OPEN', 'UPCOMING'])
                ->orderByRaw("CASE WHEN status = 'OPEN' THEN 0 ELSE 1 END")
                ->orderBy('event_date')->orderBy('id')->value('id');
            if ($dayId) {
                DB::table('prizes')->where('event_id', $eventId)->whereNull('event_day_id')->update(['event_day_id' => $dayId]);
            }
        }
    }

    public function down(): void
    {
        // Do not clear day assignments that may have been edited after migration.
    }
};
