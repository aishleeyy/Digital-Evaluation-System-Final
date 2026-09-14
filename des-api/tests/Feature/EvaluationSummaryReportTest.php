<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\ReportController;
use App\Models\Evaluation;
use App\Models\EvaluationAnswer;
use App\Models\EvaluationQuestion;
use App\Models\Event;
use App\Models\Participant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PhpOffice\PhpSpreadsheet\IOFactory;
use ReflectionMethod;
use Tests\TestCase;

class EvaluationSummaryReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_summary_calculates_numeric_and_text_scale_averages(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $event = Event::create([
            'name' => 'Evaluation Summary Test',
            'venue' => 'Test Venue',
            'start_date' => '2026-08-29',
            'end_date' => '2026-08-29',
            'status' => 'active',
        ]);

        $scaleQuestion = $this->makeQuestion(
            $event,
            'Quality of Technology/Topics presented',
            'choice',
            [
                'Outstanding',
                'Very Satisfactory',
                'Satisfactory',
                'Needs Improvement',
                'Poor',
            ],
            1
        );
        $ordinaryChoice = $this->makeQuestion(
            $event,
            'Date of Visit',
            'choice',
            ['Day 1', 'Day 2'],
            2
        );
        $numericRating = $this->makeQuestion(
            $event,
            'Overall Rating',
            'rating',
            null,
            3
        );

        $this->makeEvaluation($event, [
            $scaleQuestion->id => 'Outstanding',
            $ordinaryChoice->id => 'Day 1',
            $numericRating->id => '5',
        ]);
        $this->makeEvaluation($event, [
            $scaleQuestion->id => 'Very Satisfactory',
            $ordinaryChoice->id => 'Day 1',
            $numericRating->id => '3',
        ]);

        Sanctum::actingAs($admin);

        $controller = app(ReportController::class);
        $summaryMethod = new ReflectionMethod(
            ReportController::class,
            'evaluationSummaryReport'
        );
        $rows = $summaryMethod->invoke(
            $controller,
            $event->id,
            null
        );

        $scaleRows = $rows->where(
            'Question',
            $scaleQuestion->question
        );
        $this->assertNotEmpty($scaleRows);
        $this->assertSame(
            [4.5],
            $scaleRows->pluck('Average Rating')->unique()->values()->all()
        );

        $ordinaryRows = $rows->where(
            'Question',
            $ordinaryChoice->question
        );
        $this->assertTrue(
            $ordinaryRows->pluck('Average Rating')->every(
                fn ($average) => $average === null
            )
        );

        $numericRows = $rows->where(
            'Question',
            $numericRating->question
        );
        $this->assertSame(
            [4.0],
            $numericRows->pluck('Average Rating')->unique()->values()->all()
        );

        $excelResponse = $this->get(
            "/api/admin/reports/evaluation-summary.xlsx?event_id={$event->id}"
        )->assertOk();
        $workbook = IOFactory::load(
            $excelResponse->baseResponse->getFile()->getPathname()
        );
        $sheet = $workbook->getActiveSheet();
        $excelRows = $sheet->rangeToArray(
            "A5:F{$sheet->getHighestRow()}"
        );

        $scaleExcelRows = collect($excelRows)->where(
            0,
            $scaleQuestion->question
        );
        $this->assertNotEmpty($scaleExcelRows);
        $this->assertSame(
            [4.5],
            $scaleExcelRows
                ->pluck(5)
                ->map(fn ($average) => (float) $average)
                ->unique()
                ->values()
                ->all()
        );

        $pdfMethod = new ReflectionMethod(
            ReportController::class,
            'renderPdfHtml'
        );
        $pdfHtml = $pdfMethod->invoke(
            $controller,
            'EVALUATION SUMMARY REPORT',
            $event,
            null,
            $rows
        );

        $this->assertStringContainsString('<td>4.50</td>', $pdfHtml);
        $this->assertStringContainsString('<td>4.00</td>', $pdfHtml);

        $this->get(
            "/api/admin/reports/evaluation-summary.pdf?event_id={$event->id}"
        )
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    private function makeQuestion(
        Event $event,
        string $question,
        string $type,
        ?array $options,
        int $sortOrder
    ): EvaluationQuestion {
        return EvaluationQuestion::create([
            'event_id' => $event->id,
            'question' => $question,
            'type' => $type,
            'options' => $options,
            'allow_other' => false,
            'required' => true,
            'is_active' => true,
            'sort_order' => $sortOrder,
        ]);
    }

    private function makeEvaluation(
        Event $event,
        array $answers
    ): void {
        $participant = Participant::create([
            'event_id' => $event->id,
            'participant_code' => 'EVAL' . fake()->unique()->numerify('####'),
        ]);
        $evaluation = Evaluation::create([
            'participant_id' => $participant->id,
        ]);

        foreach ($answers as $questionId => $answer) {
            EvaluationAnswer::create([
                'evaluation_id' => $evaluation->id,
                'evaluation_question_id' => $questionId,
                'answer' => $answer,
            ]);
        }
    }
}
