<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->string('system_status', 20)
                ->default('NOT_LIVE')
                ->after('is_live');
            $table->timestamp('stopped_at')->nullable();
            $table->foreignId('stopped_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->foreignId('stopped_event_day_id')
                ->nullable()
                ->constrained('event_days')
                ->nullOnDelete();
            $table->string('shutdown_batch_id', 80)->nullable();
            $table->timestamp('reopened_at')->nullable();
            $table->foreignId('reopened_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
        });

        DB::table('events')
            ->where('is_live', true)
            ->update(['system_status' => 'LIVE']);

        Schema::table('event_days', function (Blueprint $table) {
            $table->string('archive_batch_id', 80)->nullable();
        });

        Schema::create('system_launch_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')
                ->constrained('events')
                ->cascadeOnDelete();
            $table->foreignId('event_day_id')
                ->nullable()
                ->constrained('event_days')
                ->nullOnDelete();
            $table->foreignId('admin_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->string('action', 20);
            $table->string('archive_batch_id', 80)->nullable();
            $table->timestamp('performed_at');
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['event_id', 'performed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('system_launch_audits');

        Schema::table('event_days', function (Blueprint $table) {
            $table->dropColumn('archive_batch_id');
        });

        Schema::table('events', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reopened_by');
            $table->dropConstrainedForeignId('stopped_event_day_id');
            $table->dropConstrainedForeignId('stopped_by');
            $table->dropColumn([
                'system_status',
                'stopped_at',
                'shutdown_batch_id',
                'reopened_at',
            ]);
        });
    }
};
