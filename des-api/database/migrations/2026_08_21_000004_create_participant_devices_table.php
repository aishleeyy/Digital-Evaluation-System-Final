<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('participant_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->foreignId('participant_id')->constrained('participants')->cascadeOnDelete();

            // SHA-256 hash of the client-generated device UUID (never store the raw UUID).
            $table->string('device_identifier_hash', 64);

            // Optional: a controlled kiosk/native app may later supply a real hardware identifier.
            // Stored hashed as well, kept separate so we know which trust level produced it.
            $table->string('hardware_identifier_hash', 64)->nullable();

            $table->timestamp('first_seen_at');
            $table->timestamp('last_seen_at');
            $table->timestamps();

            // The core rule: same event + same device cannot spawn a second participant.
            $table->unique(['event_id', 'device_identifier_hash']);
            $table->index('participant_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('participant_devices');
    }
};
