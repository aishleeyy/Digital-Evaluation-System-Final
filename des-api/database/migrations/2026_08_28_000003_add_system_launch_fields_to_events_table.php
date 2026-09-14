<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->boolean('is_live')
                ->default(false)
                ->after('status');

            $table->timestamp('launched_at')
                ->nullable()
                ->after('is_live');

            $table->foreignId('launched_by')
                ->nullable()
                ->after('launched_at')
                ->constrained('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropConstrainedForeignId('launched_by');
            $table->dropColumn([
                'is_live',
                'launched_at',
            ]);
        });
    }
};
