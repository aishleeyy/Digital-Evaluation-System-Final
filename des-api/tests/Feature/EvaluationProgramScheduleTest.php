<?php

namespace Tests\Feature;

use App\Models\EvaluationQuestion;
use App\Models\Event;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EvaluationProgramScheduleTest extends TestCase
{
    use RefreshDatabase;

    public function test_schedule_updates_active_questions_in_place_and_keeps_archived_questions(): void
    {
        $event = Event::create(['name' => 'RSTW 2026', 'start_date' => '2026-10-26', 'end_date' => '2026-10-28', 'status' => 'active']);
        $base = ['event_id' => $event->id, 'type' => 'choice', 'is_active' => true, 'required' => true, 'sort_order' => 1];
        $date = EvaluationQuestion::create($base + ['question' => 'Date of Visit', 'options' => ['Old date']]);
        $program = EvaluationQuestion::create($base + ['question' => 'Event/Program Attended/Visited', 'options' => ['Old program']]);
        $archived = EvaluationQuestion::create(array_merge($base, ['question' => 'Event/Program Attended/Visited', 'is_active' => false, 'options' => ['Historical program']]));
        $migration = require database_path('migrations/2026_10_15_000001_update_evaluation_program_schedule.php');
        $migration->up();
        $migration->up();
        $schedule = $program->fresh()->programs_by_date;
        $this->assertSame(['Day 1 (October 26, 2026)', 'Day 2 (October 27, 2026)', 'Day 3 (October 28, 2026)'], $date->fresh()->options);
        $this->assertSame([5, 7, 7], array_map('count', array_values($schedule)));
        $this->assertSame('Registration', array_values($schedule)[0][0]);
        foreach ($schedule as $programs) {
            $this->assertContains('S&T Exhibits and Techno Bazaar', $programs);
            foreach ($programs as $option) $this->assertContains($option, $program->fresh()->options);
        }
        $this->assertSame($date->id, $program->fresh()->date_question_id);
        $this->assertSame(['Historical program'], $archived->fresh()->options);
        $this->assertSame(3, EvaluationQuestion::count());
    }
}
