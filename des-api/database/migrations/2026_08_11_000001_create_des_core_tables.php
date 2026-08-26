<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // 1. Events Table (Holds custom category quotas)
        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->string('name')->default('DOST RSTW 2026 Central Luzon');
            $table->string('venue')->nullable()->default('Central Luzon Exhibit Center');
            $table->date('start_date')->default(now()->toDateString());
            $table->date('end_date')->default(now()->addDays(3)->toDateString());
            $table->string('status')->default('active');
            $table->unsignedInteger('minimum_required_booth_visits')->default(10);
            $table->unsignedInteger('quota_centerpiece')->default(1);
            $table->unsignedInteger('quota_big_four')->default(3);
            $table->unsignedInteger('quota_confirmed')->default(3);
            $table->unsignedInteger('quota_wildcard')->default(3);
            $table->unsignedInteger('total_required_booths')->default(10);
            $table->unsignedInteger('prize_code_validity_minutes')->default(5);
            $table->unsignedInteger('low_stock_threshold')->default(5);
            $table->timestamps();
        });

        // 2. Booths Table
        Schema::create('booths', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->default(1)->constrained('events')->cascadeOnDelete();
            $table->string('booth_name');
            $table->string('zone')->default('Zone 1');
            $table->string('category')->default('confirmed'); // centerpiece, big_four, confirmed, wildcard
            $table->text('description')->nullable();
            $table->boolean('use_custom_logo')->default(false);
            $table->string('logo_url')->nullable();
            $table->string('qr_code')->unique();
            $table->string('code')->nullable();
            $table->string('short_code')->nullable();
            $table->string('status')->default('active');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        // 3. Participants Table
        Schema::create('participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->default(1)->constrained('events')->cascadeOnDelete();
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->string('contact_number')->nullable();
            $table->string('organization')->nullable();
            $table->string('sector')->nullable()->default('Student');
            $table->string('gender')->nullable()->default('Male');
            $table->string('age_group')->nullable()->default('18-24');
            $table->string('region')->nullable()->default('Region III');
            $table->timestamps();
        });

        // 4. Participant Sessions
        Schema::create('participant_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('participant_id')->constrained('participants')->cascadeOnDelete();
            $table->string('session_token', 64)->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_active_at')->nullable();
            $table->timestamps();
        });

        // 5. Bingo Cards & Target Assignments
        Schema::create('bingo_cards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('participant_id')->unique()->constrained('participants')->cascadeOnDelete();
            $table->timestamps();
        });

        Schema::create('bingo_card_booths', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bingo_card_id')->constrained('bingo_cards')->cascadeOnDelete();
            $table->foreignId('booth_id')->constrained('booths')->cascadeOnDelete();
            $table->string('status')->default('assigned'); // assigned, completed
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['bingo_card_id', 'booth_id']);
        });

        // 6. Evaluations Table & Question Configuration
        Schema::create('evaluations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('participant_id')->unique()->constrained('participants')->cascadeOnDelete();
            $table->unsignedTinyInteger('overall_rating')->nullable()->default(5);
            $table->string('gender')->nullable();
            $table->string('age_group')->nullable();
            $table->string('region')->nullable();
            $table->string('sector')->nullable();
            $table->json('inclusive_sectors')->nullable();
            $table->text('comment')->nullable();
            $table->timestamps();
        });

        Schema::create('evaluation_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->default(1)->constrained('events')->cascadeOnDelete();
            $table->string('question', 1000);
            $table->string('type')->default('rating'); // rating, choice, text
            $table->json('options')->nullable();
            $table->boolean('allow_other')->default(false);
            $table->boolean('required')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('evaluation_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('evaluation_id')->constrained('evaluations')->cascadeOnDelete();
            $table->foreignId('evaluation_question_id')->constrained('evaluation_questions')->cascadeOnDelete();
            $table->text('answer');
            $table->timestamps();
            $table->unique(['evaluation_id', 'evaluation_question_id']);
        });

        Schema::create('evaluation_booth_ratings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('evaluation_id')->constrained('evaluations')->cascadeOnDelete();
            $table->foreignId('booth_id')->constrained('booths')->cascadeOnDelete();
            $table->unsignedTinyInteger('rating')->default(5);
            $table->timestamps();
            $table->unique(['evaluation_id', 'booth_id']);
        });

        // 7. Rewards, Prizes & Game Sessions
        Schema::create('prizes', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('description')->nullable();
            $table->string('type')->default('actual'); // actual, thank_you
            $table->integer('initial_inventory')->default(50);
            $table->integer('current_inventory')->default(50);
            $table->integer('probability_weight')->default(10);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('rewards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->default(1)->constrained('events')->cascadeOnDelete();
            $table->string('name');
            $table->decimal('value', 10, 2)->default(0);
            $table->unsignedInteger('stock')->default(50);
            $table->unsignedInteger('redeemed')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('game_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('participant_id')->constrained('participants')->cascadeOnDelete();
            $table->foreignId('evaluation_id')->nullable()->constrained('evaluations')->nullOnDelete();
            $table->integer('whack_attempts_used')->default(0);
            $table->integer('whack_highest_score')->default(0);
            $table->boolean('whack_is_won')->default(false);
            $table->boolean('wheel_spun')->default(false);
            $table->foreignId('prize_id')->nullable()->constrained('prizes')->nullOnDelete();
            $table->foreignId('reward_id')->nullable()->constrained('rewards')->nullOnDelete();
            $table->string('prize_code')->unique()->nullable();
            $table->timestamp('code_revealed_at')->nullable();
            $table->timestamp('code_expires_at')->nullable();
            $table->timestamp('claimed_at')->nullable();
            $table->string('claim_status')->default('NOT_WON');
            $table->timestamps();
        });

        Schema::create('game_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_session_id')->constrained('game_sessions')->cascadeOnDelete();
            $table->integer('attempt_number');
            $table->integer('score')->default(0);
            $table->integer('lives_remaining')->default(3);
            $table->integer('time_elapsed_seconds')->default(0);
            $table->boolean('is_win')->default(false);
            $table->timestamps();
        });

        Schema::create('event_day_archives', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->unsignedTinyInteger('day_number');
            $table->date('archive_date');
            $table->json('snapshot');
            $table->timestamps();
            $table->unique(['event_id', 'day_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_day_archives');
        Schema::dropIfExists('game_attempts');
        Schema::dropIfExists('game_sessions');
        Schema::dropIfExists('rewards');
        Schema::dropIfExists('prizes');
        Schema::dropIfExists('evaluation_booth_ratings');
        Schema::dropIfExists('evaluation_answers');
        Schema::dropIfExists('evaluation_questions');
        Schema::dropIfExists('evaluations');
        Schema::dropIfExists('bingo_card_booths');
        Schema::dropIfExists('bingo_cards');
        Schema::dropIfExists('participant_sessions');
        Schema::dropIfExists('participants');
        Schema::dropIfExists('booths');
        Schema::dropIfExists('events');
    }
};