<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $labels = [
            'Day 1 (October 1, 2026)' => 'Day 1 (October 26, 2026)',
            'Day 2 (October 2, 2026)' => 'Day 2 (October 27, 2026)',
            'Day 3 (October 3, 2026)' => 'Day 3 (October 28, 2026)',
        ];
        DB::transaction(function () use ($labels) {
            foreach (DB::table('evaluation_questions')->where('question', 'Date of Visit')->where('is_active', true)->get() as $date) {
                $options = json_decode($date->options, true) ?? [];
                $updated = array_map(fn ($option) => $labels[$option] ?? $option, $options);
                if ($options === $updated) continue;
                DB::table('evaluation_questions')->where('id', $date->id)->update(['options' => json_encode($updated)]);
                foreach (DB::table('evaluation_questions')->where('date_question_id', $date->id)->get() as $program) {
                    $schedule = json_decode($program->programs_by_date, true) ?? [];
                    $mapped = [];
                    foreach ($schedule as $day => $programs) {
                        $key = $labels[$day] ?? $day;
                        $mapped[$key] = array_values(array_unique(array_merge($mapped[$key] ?? [], $programs)));
                    }
                    DB::table('evaluation_questions')->where('id', $program->id)
                        ->update(['programs_by_date' => json_encode($mapped)]);
                }
            }
        });
    }

    public function down(): void
    {
        // Keep the approved dates and historical evaluation answers intact.
    }
};
