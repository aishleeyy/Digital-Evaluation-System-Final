<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('bingo_card_booths', function (Blueprint $table) {
            // Null for a real QR scan; 'booth_inactive' when the stamp was granted because the booth was unavailable.
            $table->string('completion_source', 30)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('bingo_card_booths', function (Blueprint $table) {
            $table->dropColumn('completion_source');
        });
    }
};
