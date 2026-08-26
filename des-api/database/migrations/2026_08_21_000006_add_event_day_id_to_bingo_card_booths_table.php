<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('bingo_card_booths', function (Blueprint $table) {
            // Which event day this booth was actually completed on (nullable until completed).
            $table->foreignId('event_day_id')->nullable()->after('status')
                ->constrained('event_days')->nullOnDelete();
            $table->index(['event_day_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('bingo_card_booths', function (Blueprint $table) {
            $table->dropConstrainedForeignId('event_day_id');
        });
    }
};
