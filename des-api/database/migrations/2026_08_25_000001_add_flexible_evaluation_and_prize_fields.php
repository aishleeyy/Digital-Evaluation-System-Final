<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('evaluation_questions', function (Blueprint $table) {
            $table->boolean('is_active')->default(true)->after('required');
        });

        Schema::table('prizes', function (Blueprint $table) {
            $table->foreignId('event_id')
                ->nullable()
                ->after('id')
                ->constrained('events')
                ->cascadeOnDelete();

            $table->boolean('is_unlimited')
                ->default(false)
                ->after('current_inventory');

            $table->unsignedInteger('sort_order')
                ->default(0)
                ->after('probability_weight');
        });

        Schema::table('game_sessions', function (Blueprint $table) {
            $table->timestamp('spun_at')->nullable()->after('wheel_spun');
        });
    }

    public function down(): void
    {
        Schema::table('game_sessions', function (Blueprint $table) {
            $table->dropColumn('spun_at');
        });

        Schema::table('prizes', function (Blueprint $table) {
            $table->dropForeign(['event_id']);
            $table->dropColumn([
                'event_id',
                'is_unlimited',
                'sort_order',
            ]);
        });

        Schema::table('evaluation_questions', function (Blueprint $table) {
            $table->dropColumn('is_active');
        });
    }
};
