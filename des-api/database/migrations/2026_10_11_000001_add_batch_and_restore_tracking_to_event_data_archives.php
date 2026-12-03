<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('event_data_archives', function (Blueprint $table) {
            $table->string('batch_id', 36)->nullable()->index();
            $table->timestamp('restored_at')->nullable();
            $table->foreignId('restored_by')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('event_data_archives', function (Blueprint $table) {
            $table->dropConstrainedForeignId('restored_by');
            $table->dropIndex(['batch_id']);
            $table->dropColumn(['batch_id', 'restored_at']);
        });
    }
};
