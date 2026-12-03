<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::table('evaluation_questions')
            ->whereIn('question', ['Comments / Suggestions for future RSTW', 'Comments and suggestions'])
            ->update(['required' => false]);
    }

    public function down(): void
    {
        // Keep evaluation form configuration as edited by administrators.
    }
};
