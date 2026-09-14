<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        $events = DB::table('events')
            ->whereNotNull('launched_at')
            ->whereIn('system_status', ['LIVE', 'STOPPED'])
            ->get();

        foreach ($events as $event) {
            $exists = DB::table('system_launch_audits')
                ->where('event_id', $event->id)
                ->where('action', 'LAUNCH')
                ->exists();

            if (!$exists) {
                DB::table('system_launch_audits')->insert([
                    'event_id' => $event->id,
                    'event_day_id' => null,
                    'admin_id' => $event->launched_by,
                    'action' => 'LAUNCH',
                    'archive_batch_id' => null,
                    'performed_at' => $event->launched_at,
                    'metadata' => json_encode([
                        'backfilled_from_existing_launch' => true,
                    ]),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        DB::table('system_launch_audits')
            ->where('metadata', 'like', '%backfilled_from_existing_launch%')
            ->delete();
    }
};
