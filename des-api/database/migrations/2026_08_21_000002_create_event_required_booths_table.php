<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Used only when events.booth_requirement_mode = 'flexible_selection'.
        // Admin explicitly checks the exact booths that must appear on every passport for the event.
        Schema::create('event_required_booths', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->foreignId('booth_id')->constrained('booths')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['event_id', 'booth_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_required_booths');
    }
};
