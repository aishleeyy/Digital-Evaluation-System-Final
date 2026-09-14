<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('participants', function (Blueprint $table) {
            $table->timestamp('evaluation_bypass_granted_at')->nullable()->after('is_plan_b');
            $table->foreignId('evaluation_bypass_granted_by')
                ->nullable()
                ->after('evaluation_bypass_granted_at')
                ->constrained('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('participants', function (Blueprint $table) {
            $table->dropConstrainedForeignId('evaluation_bypass_granted_by');
            $table->dropColumn('evaluation_bypass_granted_at');
        });
    }
};
