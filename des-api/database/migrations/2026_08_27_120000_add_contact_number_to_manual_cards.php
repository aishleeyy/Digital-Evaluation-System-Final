<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('manual_cards', function (Blueprint $table) {
            $table->string('contact_number', 32)->nullable()->after('prize_status');
        });
    }

    public function down(): void
    {
        Schema::table('manual_cards', function (Blueprint $table) {
            $table->dropColumn('contact_number');
        });
    }
};
