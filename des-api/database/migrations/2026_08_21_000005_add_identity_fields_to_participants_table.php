<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('participants', function (Blueprint $table) {
            // Short, human-readable, admin-typeable code e.g. "HQ5P4P". Looked up case-insensitively.
            $table->string('participant_code', 12)->nullable()->after('id');

            // The event day the participant FIRST registered on. Identity persists across all 3 days;
            // this is only "when did this participant first show up", not a daily activity record.
            $table->foreignId('registered_event_day_id')->nullable()
                ->after('event_id')->constrained('event_days')->nullOnDelete();

            $table->unique(['event_id', 'participant_code']);
        });
    }

    public function down(): void
    {
        Schema::table('participants', function (Blueprint $table) {
            $table->dropUnique(['event_id', 'participant_code']);
            $table->dropConstrainedForeignId('registered_event_day_id');
            $table->dropColumn('participant_code');
        });
    }
};
