<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('prize_releases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('participant_id')->unique()->constrained('participants')->cascadeOnDelete();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->foreignId('event_day_id')->nullable()->constrained('event_days')->nullOnDelete();

            // Prize name/reference as resolved from the external Game system integration at the time
            // completion was checked, OR set manually by an admin if there is no game integration.
            $table->string('prize_name')->nullable();
            $table->string('external_prize_reference')->nullable();
            $table->string('prize_source')->default('none'); // external_game | manual | none

            // NOT_RELEASED | RELEASED
            $table->string('status')->default('NOT_RELEASED');
            $table->timestamp('released_at')->nullable();
            $table->foreignId('released_by_admin_id')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prize_releases');
    }
};
