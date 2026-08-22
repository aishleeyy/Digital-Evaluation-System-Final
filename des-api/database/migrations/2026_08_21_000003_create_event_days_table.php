<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('event_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->unsignedTinyInteger('day_number');
            $table->date('event_date');
            // UPCOMING | OPEN | CLOSED | ARCHIVED
            $table->string('status')->default('UPCOMING');
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
            $table->unique(['event_id', 'day_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_days');
    }
};
