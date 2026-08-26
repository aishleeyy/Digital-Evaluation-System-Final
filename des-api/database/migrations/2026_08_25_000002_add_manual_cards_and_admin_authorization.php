<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('manual_cards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->foreignId('participant_id')->unique()->constrained('participants')->cascadeOnDelete();
            $table->foreignId('event_day_id')->nullable()->constrained('event_days')->nullOnDelete();
            $table->foreignId('admin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('card_number', 64);
            $table->timestamp('registered_at');
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['event_id', 'card_number']);
            $table->index(['event_id', 'event_day_id']);
        });

        Schema::create('admin_authorization_qrs', function (Blueprint $table) {
            $table->id();
            $table->string('scope', 40)->unique()->default('shared');
            $table->string('token_hash', 64)->unique();
            $table->text('token_encrypted');
            $table->timestamp('rotated_at')->nullable();
            $table->timestamps();
        });

        Schema::create('admin_action_authorizations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('action', 80);
            $table->string('target_type', 80)->nullable();
            $table->unsignedBigInteger('target_id')->nullable();
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'action', 'expires_at']);
            $table->index(['target_type', 'target_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_action_authorizations');
        Schema::dropIfExists('admin_authorization_qrs');
        Schema::dropIfExists('manual_cards');
    }
};
