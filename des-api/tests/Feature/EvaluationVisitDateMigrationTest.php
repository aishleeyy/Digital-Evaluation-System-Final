<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\EvaluationQuestion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EvaluationVisitDateMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_dates_move_with_their_programs_without_reseeding_questions(): void
    {
        $event = Event::create(['name' => 'RSTW 2026', 'start_date' => '2026-10-01', 'end_date' => '2026-10-03', 'status' => 'active']);
        $old = ['Day 1 (October 1, 2026)', 'Day 2 (October 2, 2026)', 'Day 3 (October 3, 2026)'];
        $new = ['Day 1 (October 26, 2026)', 'Day 2 (October 27, 2026)', 'Day 3 (October 28, 2026)'];
        $base = ['event_id' => $event->id, 'type' => 'choice', 'is_active' => true, 'required' => true, 'sort_order' => 1];
        $date = EvaluationQuestion::create($base + ['question' => 'Date of Visit', 'options' => $old]);
        $program = EvaluationQuestion::create($base + ['question' => 'Event/Program Attended/Visited', 'options' => ['Opening', 'Workshop', 'Closing'], 'date_question_id' => $date->id,
            'programs_by_date' => array_combine($old, [['Opening'], ['Workshop'], ['Closing']])]);
        $archived = EvaluationQuestion::create(array_merge($base, ['question' => 'Date of Visit', 'is_active' => false, 'options' => $old]));
        $migration = require database_path('migrations/2026_09_21_000001_update_evaluation_visit_dates.php');
        $migration->up();
        $migration->up();
        $this->assertSame($new, $date->fresh()->options);
        $this->assertSame(array_combine($new, [['Opening'], ['Workshop'], ['Closing']]), $program->fresh()->programs_by_date);
        $this->assertSame($old, $archived->fresh()->options);
        $this->assertSame(3, EvaluationQuestion::count());
        $this->assertSame('2026-10-01', $event->fresh()->start_date->toDateString());
    }
}
