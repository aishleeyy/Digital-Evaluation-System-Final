<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::table('evaluation_questions')
            ->whereIn('question', [
                'Comments / Suggestions for future RSTW',
                'Comments and suggestions',
            ])
            ->where('required', false)
            ->update(['required' => true]);
    }

    public function down(): void
    {
        // Keep administrator-edited evaluation configuration intact on rollback.
    }
};
