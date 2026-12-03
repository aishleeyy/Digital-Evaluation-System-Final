<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\ReportController;
use App\Models\Evaluation;
use App\Models\EvaluationAnswer;
use App\Models\EvaluationQuestion;
use App\Models\Event;
use App\Models\EventDay;
use App\Models\Participant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PhpOffice\PhpSpreadsheet\IOFactory;
use ReflectionMethod;
use Tests\TestCase;

class EvaluationFeedbackReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_feedback_report_keeps_low_rating_explanations_and_general_comments_separate(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        Sanctum::actingAs($admin);
        $event = Event::create([
            'name' => 'Feedback Report Test',
            'venue' => 'Test Venue',
            'start_date' => '2026-10-07',
            'end_date' => '2026-10-08',
            'status' => 'active',
        ]);
        $day = EventDay::create(['event_id' => $event->id, 'day_number' => 1, 'event_date' => '2026-10-07', 'status' => 'CLOSED']);
        $rating = EvaluationQuestion::create([
            'event_id' => $event->id,
            'question' => 'Venue and Facilities',
            'type' => 'choice',
            'options' => ['Outstanding', 'Very Satisfactory', 'Satisfactory', 'Needs Improvement', 'Poor'],
            'required' => true,
            'is_active' => true,
            'sort_order' => 1,
        ]);
        $comments = EvaluationQuestion::create([
            'event_id' => $event->id,
            'question' => '11. Comments / Suggestions for future RSTW',
            'type' => 'text',
            'required' => false,
            'is_active' => true,
            'sort_order' => 11,
        ]);

        $this->makeEvaluation($event, $day, $rating, $comments, 'Poor', 'Add more seating.', 'More hands-on exhibits.');
        $this->makeEvaluation($event, $day, $rating, $comments, 'Needs Improvement', 'Improve the audio.', '');
        $this->makeEvaluation($event, $day, $rating, $comments, 'Outstanding', 'Optional high rating note.', '');
        $this->makeEvaluation($event, $day, $rating, $comments, 'Poor', '', '');

        $response = $this->get("/api/admin/reports/evaluation-feedback.xlsx?event_id={$event->id}&day=1")->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'evaluation-feedback-');
        file_put_contents($path, $response->streamedContent());
        $workbook = IOFactory::load($path);
        @unlink($path);
        $sheet = $workbook->getActiveSheet();
        $this->assertSame('Evaluation Feedback', $sheet->getTitle());
        $this->assertSame('Participant ID', $sheet->getCell('A4')->getValue());
        $this->assertSame('Written Feedback', $sheet->getCell('E4')->getValue());
        $this->assertStringContainsString('Total Question-Specific Feedback: 2', (string) $sheet->getCell('A2')->getValue());
        $this->assertSame('SECTION 1 — QUESTION-SPECIFIC IMPROVEMENT FEEDBACK', $sheet->getCell('A5')->getValue());
        $this->assertSame('SECTION 2 — GENERAL COMMENTS / SUGGESTIONS', $sheet->getCell('A8')->getValue());
        $this->assertSame('1F4E78', $sheet->getStyle('A5')->getFill()->getStartColor()->getRGB());
        $this->assertSame('Needs Improvement', $sheet->getCell('D6')->getValue());
        $this->assertSame('Poor', $sheet->getCell('D7')->getValue());
        $this->assertSame('More hands-on exhibits.', $sheet->getCell('E9')->getValue());
        $allValues = implode(' ', array_map('strval', array_merge(...$sheet->toArray(null, true, true, false))));
        $this->assertStringNotContainsString('Optional high rating note.', $allValues);
        $this->assertStringContainsString('Add more seating.', $allValues);
        $this->assertStringNotContainsString('More than enough seating.', $allValues);
        $workbook->disconnectWorksheets();
        unset($workbook, $sheet);
        gc_collect_cycles();

        $pdf = $this->get("/api/admin/reports/evaluation-feedback.pdf?event_id={$event->id}&day=1")->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        $controller = app(ReportController::class);
        $method = new ReflectionMethod(ReportController::class, 'evaluationFeedbackReport');
        $filtered = $method->invoke($controller, $event->id, $day, [
            'evaluation_question_id' => $rating->id,
            'evaluation_rating' => 'Poor',
        ]);
        $specificFeedback = $filtered->where('Section', 'SECTION 1 — QUESTION-SPECIFIC IMPROVEMENT FEEDBACK');
        $this->assertCount(1, $specificFeedback);
        $this->assertSame('Add more seating.', $specificFeedback->first()['Written Feedback']);
    }

    private function makeEvaluation(Event $event, EventDay $day, EvaluationQuestion $rating, EvaluationQuestion $comments, string $choice, string $remarks, string $general): void
    {
        $participant = Participant::create([
            'event_id' => $event->id,
            'registered_event_day_id' => $day->id,
            'participant_code' => 'FB' . fake()->unique()->numerify('######'),
            'name' => 'Feedback Respondent',
        ]);
        $evaluation = Evaluation::create(['participant_id' => $participant->id, 'privacy_consent_at' => now()]);
        EvaluationAnswer::create([
            'evaluation_id' => $evaluation->id,
            'evaluation_question_id' => $rating->id,
            'answer' => $choice,
            'remarks' => $remarks,
        ]);
        if ($general !== '') {
            EvaluationAnswer::create([
                'evaluation_id' => $evaluation->id,
                'evaluation_question_id' => $comments->id,
                'answer' => $general,
            ]);
        }
    }
}
