<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('event_days', function (Blueprint $table) {

            /*
             * Remove the old uniqueness rule.
             *
             * day_number needs to be allowed to change when dates are
             * automatically rearranged chronologically.
             */
            $table->dropUnique(
                'event_days_event_id_day_number_unique'
            );

            /*
             * A particular calendar date may only exist once
             * for a particular event.
             */
            $table->unique(
                [
                    'event_id',
                    'event_date',
                ],
                'event_days_event_id_event_date_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::table('event_days', function (Blueprint $table) {

            $table->dropUnique(
                'event_days_event_id_event_date_unique'
            );

            $table->unique(
                [
                    'event_id',
                    'day_number',
                ],
                'event_days_event_id_day_number_unique'
            );
        });
    }
};