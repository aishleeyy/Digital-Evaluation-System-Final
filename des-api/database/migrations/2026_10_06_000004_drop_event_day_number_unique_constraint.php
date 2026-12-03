<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $index = collect(Schema::getIndexes('event_days'))
            ->firstWhere('name', 'event_days_event_id_day_number_unique');

        if ($index) {
            Schema::table('event_days', function (Blueprint $table) {
                $table->dropUnique('event_days_event_id_day_number_unique');
            });
        }
    }

    public function down(): void
    {
        // Day numbers are renumbered chronologically and cannot be unique
        // during in-place updates while the order changes.
    }
};
