<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('participant_devices', function (Blueprint $table) {
            $table->string('first_ip_address', 45)
                ->nullable()
                ->after('hardware_identifier_hash');

            $table->string('last_ip_address', 45)
                ->nullable()
                ->after('first_ip_address');
        });
    }

    public function down(): void
    {
        Schema::table('participant_devices', function (Blueprint $table) {
            $table->dropColumn([
                'first_ip_address',
                'last_ip_address',
            ]);
        });
    }
};