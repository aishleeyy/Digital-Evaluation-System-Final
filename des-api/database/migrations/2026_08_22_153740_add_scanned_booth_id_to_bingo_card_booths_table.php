<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table(
            'bingo_card_booths',
            function (Blueprint $table) {

                $table
                    ->foreignId(
                        'scanned_booth_id'
                    )

                    ->nullable()

                    ->after(
                        'booth_id'
                    )

                    ->constrained(
                        'booths'
                    )

                    ->nullOnDelete();
            }
        );
    }

    public function down(): void
    {
        Schema::table(
            'bingo_card_booths',
            function (Blueprint $table) {

                $table
                    ->dropConstrainedForeignId(
                        'scanned_booth_id'
                    );
            }
        );
    }
};