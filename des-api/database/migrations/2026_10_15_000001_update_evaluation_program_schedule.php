<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $schedule = json_decode(file_get_contents(database_path('event-setup/evaluation-schedule.json')), true, 512, JSON_THROW_ON_ERROR);
        $options = array_values(array_unique(array_merge(...array_values($schedule))));

        DB::transaction(function () use ($schedule, $options) {
            foreach (DB::table('evaluation_questions')->where('question', 'Date of Visit')->where('is_active', true)->get() as $date) {
                DB::table('evaluation_questions')->where('id', $date->id)->update(['options' => json_encode(array_keys($schedule))]);
                DB::table('evaluation_questions')->where('event_id', $date->event_id)
                    ->where('question', 'Event/Program Attended/Visited')->where('is_active', true)
                    ->update([
                        'options' => json_encode($options),
                        'date_question_id' => $date->id,
                        'programs_by_date' => json_encode($schedule),
                    ]);
            }
        });
    }

    public function down(): void
    {
        // Preserve the published schedule and historical evaluation answers.
    }
};
