<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('evaluations', function (Blueprint $table) {
            $table
                ->timestamp('privacy_consent_at')
                ->nullable()
                ->after('comment');
        });

        Schema::table('manual_cards', function (Blueprint $table) {
            $table
                ->string('prize_name')
                ->nullable()
                ->after('card_number');

            $table
                ->string('prize_status', 20)
                ->default('UNCLAIMED')
                ->after('prize_name');

            $table
                ->boolean('booth_completed')
                ->default(true)
                ->after('prize_status');

            $table
                ->boolean('evaluation_completed')
                ->default(true)
                ->after('booth_completed');
        });
    }

    public function down(): void
    {
        Schema::table('manual_cards', function (Blueprint $table) {
            $table->dropColumn([
                'prize_name',
                'prize_status',
                'booth_completed',
                'evaluation_completed',
            ]);
        });

        Schema::table('evaluations', function (Blueprint $table) {
            $table->dropColumn(
                'privacy_consent_at'
            );
        });
    }
};