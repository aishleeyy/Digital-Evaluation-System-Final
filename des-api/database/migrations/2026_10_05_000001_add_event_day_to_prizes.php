<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('prizes', function (Blueprint $table) {
            $table->foreignId('event_day_id')->nullable()->after('event_id')->constrained('event_days')->nullOnDelete();
            $table->index(['event_id', 'event_day_id', 'is_active'], 'prizes_event_day_active_index');
        });
    }

    public function down(): void
    {
        Schema::table('prizes', function (Blueprint $table) {
            $table->dropIndex('prizes_event_day_active_index');
            $table->dropConstrainedForeignId('event_day_id');
        });
    }
};
