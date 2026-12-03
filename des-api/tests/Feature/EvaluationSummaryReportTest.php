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
        $path = tempnam(sys_get_temp_dir(), 'evaluation-summary-');
        file_put_contents($path, $excelResponse->streamedContent());
        $workbook = IOFactory::load($path);
        @unlink($path);
        $this->assertSame(['Evaluation Summary', 'Raw Responses', 'Reference Lists'], $workbook->getSheetNames());
        $sheet = $workbook->getSheetByName('Evaluation Summary');
        $raw = $workbook->getSheetByName('Raw Responses');
        $this->assertSame('Evaluation Question', $sheet->getCell('A49')->getValue());
        $this->assertSame('Rating Choice', $sheet->getCell('B49')->getValue());
        $this->assertSame('Q1 - Quality of Technology/Topics presented', $raw->getCell('J1')->getValue());
        $this->assertSame('Outstanding', $raw->getCell('J2')->getValue());
        $this->assertSame('Very Satisfactory', $raw->getCell('J3')->getValue());
        $this->assertSame(1, (int) $sheet->getCell('C50')->getCalculatedValue());
        $this->assertSame(1, (int) $sheet->getCell('C51')->getCalculatedValue());
        $this->assertEqualsWithDelta(4.5, (float) $sheet->getCell('E50')->getCalculatedValue(), 0.0001);
        $workbook->disconnectWorksheets();
        unset($workbook, $sheet, $raw);
        gc_collect_cycles();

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

    public function test_reports_show_missing_answer_rows_and_keep_conditional_text_fields(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $event = Event::create([
            'name' => 'Evaluation Completeness Test',
            'venue' => 'Test Venue',
            'start_date' => '2026-08-29',
            'end_date' => '2026-08-29',
            'status' => 'active',
        ]);
        $required = $this->makeQuestion($event, 'Required question', 'rating', null, 1);
        $comment = $this->makeQuestion($event, 'Comments and suggestions', 'text', null, 2);
        $retiredQuestion = $this->makeQuestion($event, 'Retired question', 'choice', ['Yes', 'No'], 3);
        $retiredQuestion->update(['is_active' => false]);

        $this->makeEvaluation($event, [$required->id => '5']);
        $evaluation = Evaluation::query()->whereHas('participant', fn ($query) => $query->where('event_id', $event->id))->firstOrFail();
        $participant = $evaluation->participant;
        $this->assertNull($participant->name, 'Participant name is optional.');
        EvaluationAnswer::create([
            'evaluation_id' => $evaluation->id,
            'evaluation_question_id' => $comment->id,
            'answer' => 'Other',
            'other_text' => 'More exhibits, please',
            'remarks' => 'The event was useful',
        ]);
        $this->makeEvaluation($event, []);

        Sanctum::actingAs($admin);
        $controller = app(ReportController::class);
        $summaryMethod = new ReflectionMethod(ReportController::class, 'evaluationSummaryReport');
        $summary = $summaryMethod->invoke($controller, $event->id, null);
        $missing = $summary->first(fn ($row) => $row['Question'] === 'Required question'
            && $row['Answer / Response'] === 'No response recorded');
        $this->assertNotNull($missing);
        $this->assertSame(1, $missing['Count']);
        $this->assertSame(0.5, $missing['Percentage']);
        $this->assertSame('Section 3 — Event Evaluation / Ratings', $missing['Section']);
        $this->assertFalse($summary->contains(fn ($row) => $row['Question'] === 'Retired question'));

        $responsesMethod = new ReflectionMethod(ReportController::class, 'evaluationResponsesReport');
        $responses = $responsesMethod->invoke($controller, $event->id, null);
        $requiredRow = $responses->first(fn ($row) => $row['Question'] === 'Required question'
            && $row['Answer'] === 'No response recorded');
        $commentRow = $responses->first(fn ($row) => $row['Question'] === 'Comments and suggestions'
            && $row['Answer'] === 'Other');
        $this->assertSame('No response recorded', $requiredRow['Answer']);
        $this->assertSame('More exhibits, please', $commentRow['Other Response']);
        $this->assertSame('The event was useful', $commentRow['Remarks']);
        $this->assertFalse($responses->contains(fn ($row) => $row['Question'] === 'Retired question'));

        $excel = $this->get("/api/admin/reports/evaluation-responses.xlsx?event_id={$event->id}")->assertOk();
        $sheet = IOFactory::load($excel->baseResponse->getFile()->getPathname())->getActiveSheet();
        $this->assertSame([
            'Participant Code', 'Participant Name', 'Event Day', 'Submitted At', 'Section', 'Question', 'Type',
            'Answer', 'Other Response', 'Remarks', 'Wheel Spun', 'Prize',
        ], $sheet->rangeToArray('A4:L4')[0]);
        $excelRows = $sheet->rangeToArray('A5:L'.$sheet->getHighestRow());
        $commentExcelRow = collect($excelRows)->first(fn ($row) => $row[5] === 'Comments and suggestions');
        $this->assertSame('The event was useful', $commentExcelRow[9]);
        $sheet->getParent()->disconnectWorksheets();
        unset($sheet, $excelRows, $commentExcelRow);
        gc_collect_cycles();
    }

    public function test_evaluation_responses_mark_questions_added_after_submission(): void
    {
        $event = Event::create([
            'name' => 'Question Version Test',
            'venue' => 'Test Venue',
            'start_date' => '2026-08-29',
            'end_date' => '2026-08-29',
            'status' => 'active',
        ]);
        $this->makeEvaluation($event, []);
        $evaluation = Evaluation::query()->firstOrFail();
        $question = $this->makeQuestion($event, 'Later question', 'text', null, 1);
        $question->forceFill(['created_at' => now()->addSecond()])->save();

        $responsesMethod = new ReflectionMethod(ReportController::class, 'evaluationResponsesReport');
        $rows = $responsesMethod->invoke(app(ReportController::class), $event->id, null);
        $laterRow = $rows->first(fn ($row) => $row['Question'] === 'Later question');

        $this->assertSame($evaluation->participant->participant_code, $laterRow['Participant Code']);
        $this->assertSame('Question added after submission', $laterRow['Answer']);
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
