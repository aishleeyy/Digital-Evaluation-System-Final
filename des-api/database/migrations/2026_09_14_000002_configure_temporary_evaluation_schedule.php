<?php
use Illuminate\Database\Migrations\Migration;
return new class extends Migration {
    public function up(): void
    {
        // User-approved temporary grouping; leave operational event dates and historical answers intact.
        $dates = ['Day 1 (October 1, 2026)', 'Day 2 (October 2, 2026)', 'Day 3 (October 3, 2026)'];
        foreach (\Illuminate\Support\Facades\DB::table('evaluation_questions')->where('question', 'Date of Visit')->where('is_active', true)->get() as $date) {
            $program = \Illuminate\Support\Facades\DB::table('evaluation_questions')->where('event_id', $date->event_id)
                ->where('question', 'Event/Program Attended/Visited')->where('is_active', true)->first();
            if (!$program) continue;
            $options = json_decode($program->options, true) ?? [];
            if (count($options) !== 15 || $options[0] !== 'Opening Ceremony' || $options[14] !== 'PRAISE CL Ceremonies') continue;
            \Illuminate\Support\Facades\DB::table('evaluation_questions')->where('id', $date->id)->update(['options' => json_encode($dates)]);
            \Illuminate\Support\Facades\DB::table('evaluation_questions')->where('id', $program->id)->update([
                'date_question_id' => $date->id,
                'programs_by_date' => json_encode([
                    $dates[0] => array_slice($options, 0, 7),
                    $dates[1] => array_slice($options, 7, 5),
                    $dates[2] => array_slice($options, 12),
                ]),
            ]);
        }
    }
    public function down(): void
    {
        // Preserve the configured date labels; schema rollback removes the schedule fields.
    }
};
