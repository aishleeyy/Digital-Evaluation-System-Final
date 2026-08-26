<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            // 'fixed_quotas'  -> use quota_centerpiece / quota_big_four / quota_confirmed / quota_wildcard
            // 'flexible_selection' -> use the event_required_booths pivot (admin picks exact booths)
            $table->string('booth_requirement_mode')->default('fixed_quotas')->after('total_required_booths');

            // Whether the Centerpiece/Teki booth must always appear on every passport regardless of quota math.
            $table->boolean('centerpiece_always_included')->default(true)->after('booth_requirement_mode');
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn(['booth_requirement_mode', 'centerpiece_always_included']);
        });
    }
};
