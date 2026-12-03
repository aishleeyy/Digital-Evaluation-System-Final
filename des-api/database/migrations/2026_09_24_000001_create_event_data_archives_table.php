<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('event_data_archives', function (Blueprint $table) {
            $table->id();
            // No foreign keys: archive rows outlive the source rows and events.
            $table->string('source_table', 100)->index();
            $table->string('source_id', 120)->nullable()->index();
            $table->unsignedBigInteger('event_id')->nullable()->index();
            $table->foreignId('archived_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 120)->default('record_removed');
            $table->json('record_data');
            $table->timestamp('archived_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_data_archives');
    }
};
