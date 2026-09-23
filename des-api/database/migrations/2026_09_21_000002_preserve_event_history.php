<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('system_state', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->string('value');
        });
        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            // Deliberately independent of foreign keys: deleted records keep their history.
            $table->unsignedBigInteger('event_id')->nullable()->index();
            $table->unsignedBigInteger('admin_id')->nullable();
            $table->string('action');
            $table->string('subject_type');
            $table->unsignedBigInteger('subject_id');
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->timestamp('created_at')->index();
        });
        // Existing unlimited outcomes become finite using their recorded quantities.
        // Zero-stock outcomes must be configured by the administrator before launch.
        DB::table('prizes')->update(['is_unlimited' => false]);
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
        Schema::dropIfExists('system_state');
    }
};
