<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('participants', function (Blueprint $table) {
            $table->index(['event_id', 'registered_event_day_id', 'created_at'], 'participants_event_day_created_index');
            $table->index(['event_id', 'is_plan_b'], 'participants_event_mode_index');
        });

        Schema::table('bingo_card_booths', function (Blueprint $table) {
            $table->index(['bingo_card_id', 'status'], 'bingo_card_booths_card_status_index');
            $table->index(['booth_id', 'status'], 'bingo_card_booths_booth_status_index');
        });

        Schema::table('booths', function (Blueprint $table) {
            $table->index(['event_id', 'status', 'category'], 'booths_event_status_category_index');
        });

        Schema::table('game_sessions', function (Blueprint $table) {
            $table->index(['participant_id', 'wheel_spun'], 'game_sessions_participant_spun_index');
        });

        Schema::table('evaluation_questions', function (Blueprint $table) {
            $table->index(['event_id', 'is_active', 'sort_order'], 'evaluation_questions_event_active_order_index');
        });

        Schema::table('prizes', function (Blueprint $table) {
            $table->index(['event_id', 'is_active', 'sort_order'], 'prizes_event_active_order_index');
        });
    }

    public function down(): void
    {
        Schema::table('participants', function (Blueprint $table) {
            $table->dropIndex('participants_event_day_created_index');
            $table->dropIndex('participants_event_mode_index');
        });

        Schema::table('bingo_card_booths', function (Blueprint $table) {
            $table->dropIndex('bingo_card_booths_card_status_index');
            $table->dropIndex('bingo_card_booths_booth_status_index');
        });

        Schema::table('booths', fn (Blueprint $table) => $table->dropIndex('booths_event_status_category_index'));
        Schema::table('game_sessions', fn (Blueprint $table) => $table->dropIndex('game_sessions_participant_spun_index'));
        Schema::table('evaluation_questions', fn (Blueprint $table) => $table->dropIndex('evaluation_questions_event_active_order_index'));
        Schema::table('prizes', fn (Blueprint $table) => $table->dropIndex('prizes_event_active_order_index'));
    }
};
