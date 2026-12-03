<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $dateIndex = collect(Schema::getIndexes('event_days'))
            ->firstWhere('name', 'event_days_event_id_event_date_unique');

        if ($dateIndex) {
            Schema::table('event_days', function (Blueprint $table) {
                $table->dropUnique('event_days_event_id_event_date_unique');
            });
        }
    }

    public function down(): void
    {
        // Multiple manually created days may share a calendar date, so a
        // unique date constraint cannot be restored safely after this change.
    }
};
