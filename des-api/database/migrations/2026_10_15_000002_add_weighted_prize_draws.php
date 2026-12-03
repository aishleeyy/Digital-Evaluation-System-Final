<?php

use App\Services\PrizeInventory;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prizes', function (Blueprint $table) {
            $table->string('value_tier')->default('Consolation');
        });
        // No cascading references: completed draws survive inventory edits and event archiving.
        Schema::create('prize_draws', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('game_session_id')->unique();
            $table->unsignedBigInteger('participant_id');
            $table->string('participant_code');
            $table->unsignedBigInteger('event_id')->index();
            $table->unsignedBigInteger('event_day_id')->nullable()->index();
            $table->unsignedBigInteger('prize_id');
            $table->string('prize_name');
            $table->string('value_tier');
            $table->timestamp('drawn_at');
            $table->json('probability_configuration');
        });
        foreach (DB::table('prizes')->get() as $prize) {
            DB::table('prizes')->where('id', $prize->id)->update(PrizeInventory::defaults($prize->name, $prize->type));
        }
        // Historical odds were not recorded; never fabricate configurations for old draws.
    }

    public function down(): void
    {
        Schema::dropIfExists('prize_draws');
        Schema::table('prizes', fn (Blueprint $table) => $table->dropColumn('value_tier'));
    }
};
