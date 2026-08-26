<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('manual_cards', function (Blueprint $table) {
            $table->dropUnique('manual_cards_event_id_card_number_unique');
            $table->index(
                ['event_id', 'card_number'],
                'manual_cards_event_id_card_number_index'
            );
        });
    }

    public function down(): void
    {
        Schema::table('manual_cards', function (Blueprint $table) {
            $table->dropIndex('manual_cards_event_id_card_number_index');
            $table->unique(
                ['event_id', 'card_number'],
                'manual_cards_event_id_card_number_unique'
            );
        });
    }
};
