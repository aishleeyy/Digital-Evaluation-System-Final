<?php

namespace Tests\Feature;

use App\Models\Evaluation;
use App\Models\EvaluationAnswer;
use App\Models\EvaluationQuestion;
use App\Models\Event;
use App\Models\Participant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class EvaluationSummaryWorkbookTest extends TestCase
{
    use RefreshDatabase;

    public function test_approved_summary_workbook_is_populated_from_evaluation_responses(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $event = Event::create([
            'name' => 'Workbook Summary Test',
            'venue' => 'Test Venue',
            'start_date' => '2026-10-01',
            'end_date' => '2026-10-03',
            'status' => 'active',
        ]);

        $date = $this->question($event, 'Date of Visit', ['Day 1 (October 26, 2026)', 'Day 2 (October 27, 2026)', 'Day 3 (October 28, 2026)'], 1);
        $program = $this->question($event, 'Event/Program Attended/Visited', ['Opening Ceremony', 'Project Showcase'], 2);
        $heard = $this->question($event, 'How did you know/hear about the 2026 Central Luzon RSTW Celebration?', ['Invitation Letter', 'Posters'], 3);
        $ratingOptions = ['Outstanding', 'Very Satisfactory', 'Satisfactory', 'Needs Improvement', 'Poor'];
        // Legacy inactive rows can share the rating choices and sort order.
        // Keep one first by ID to ensure it cannot shift all later workbook rows.
        $inactiveDuplicate = $this->question($event, 'Old inactive rating question', $ratingOptions, 4);
        $inactiveDuplicate->update(['is_active' => false]);
        $quality = $this->question($event, 'Quality of Technology/Topics presented on the attended event', $ratingOptions, 4);
        $future = $this->question($event, 'Will you attend this event again in the future?', ['Yes', 'No'], 13);
        $zeroRating = $this->question($event, 'Question with no submitted ratings', $ratingOptions, 5);
        $nextRating = $this->question($event, 'Next active rating question', $ratingOptions, 6);
        $comments = $this->question($event, 'Comments / Suggestions for future RSTW', [], 14);

        $this->evaluation($event, 'Government', [
            $date->id => 'Day 1 (October 26, 2026)',
            $program->id => ['Opening Ceremony', 'Project Showcase'],
            $heard->id => ['Invitation Letter', 'Posters'],
            $quality->id => 'Outstanding',
            $nextRating->id => 'Very Satisfactory',
            $future->id => 'Yes',
            $comments->id => 'More hands-on science activities, please.',
        ]);
        $this->evaluation($event, 'Private Sector', [
            $date->id => 'Day 1 (October 26, 2026)',
            $program->id => ['Project Showcase'],
            $heard->id => ['Invitation Letter'],
            $quality->id => 'Very Satisfactory',
            $future->id => 'No',
        ]);
        $this->evaluation($event, 'Other', [
            $date->id => 'Day 2 (October 27, 2026)',
            $future->id => 'Yes',
        ]);

        Sanctum::actingAs($admin);
        $response = $this->get("/api/admin/reports/evaluation-summary.xlsx?event_id={$event->id}")->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'evaluation-summary-');
        file_put_contents($path, $response->streamedContent());
        $workbook = IOFactory::load($path);
        @unlink($path);

        $this->assertSame(['Evaluation Summary', 'Raw Responses', 'Reference Lists'], $workbook->getSheetNames());
        $summary = $workbook->getSheetByName('Evaluation Summary');
        $raw = $workbook->getSheetByName('Raw Responses');
        $this->assertSame('2026 CENTRAL LUZON RSTW — BINGO CARD EVALUATION SUMMARY REPORT', $summary->getCell('A1')->getValue());
        $this->assertSame('Affiliation', $summary->getCell('A9')->getValue());
        $this->assertSame('Non-Profit / NGO', $summary->getCell('A13')->getValue());
        $this->assertSame('Rating Choice', $summary->getCell('B49')->getValue());
        $this->assertSame('SECTION 3 — FUTURE ATTENDANCE', $summary->getCell('A104')->getValue());
        $this->assertSame('Weighted Mean', $summary->getCell('E49')->getValue());
        $this->assertSame('Verbal Interpretation', $summary->getCell('F49')->getValue());
        $this->assertSame('OVERALL EXPERIENCE WEIGHTED MEAN', $summary->getCell('C4')->getValue());
        $this->assertSame(108, $summary->getHighestRow());
        $this->assertSame('Yes', $raw->getCell('S2')->getValue());
        $this->assertSame('Participant ID', $raw->getCell('A1')->getValue());
        $this->assertSame('Affiliation', $raw->getCell('E1')->getValue());
        $this->assertSame('Day 1 (October 26, 2026)', $raw->getCell('G2')->getValue());
        $this->assertSame('Opening Ceremony; Project Showcase', $raw->getCell('H2')->getValue());
        $this->assertSame('Invitation Letter; Posters', $raw->getCell('I2')->getValue());
        $this->assertSame('S', $raw->getHighestColumn());
        $this->assertSame('Q1 - Quality of Technology/Topics presented on the attended event', $raw->getCell('J1')->getValue());
        $this->assertSame('Q2 - Question with no submitted ratings', $raw->getCell('K1')->getValue());
        $this->assertSame('Q3 - Next active rating question', $raw->getCell('L1')->getValue());
        $this->assertStringContainsString('1. Quality of Technology/Topics presented on the attended event', (string) $summary->getCell('A50')->getValue());

        $this->assertSame(3, (int) $summary->getCell('A5')->getCalculatedValue());
        $this->assertSame(1, (int) $summary->getCell('C10')->getCalculatedValue());
        $this->assertSame(1, (int) $summary->getCell('C11')->getCalculatedValue());
        $this->assertSame(0, (int) $summary->getCell('C12')->getCalculatedValue());
        $this->assertSame(0, (int) $summary->getCell('C13')->getCalculatedValue());
        $this->assertEqualsWithDelta(0.0, (float) $summary->getCell('D12')->getCalculatedValue(), 0.0001);
        $this->assertSame(1, (int) $summary->getCell('C15')->getCalculatedValue());
        $this->assertEqualsWithDelta(1 / 3, (float) $summary->getCell('D10')->getCalculatedValue(), 0.0001);
        $this->assertSame(1, (int) $summary->getCell('C23')->getCalculatedValue());
        $this->assertSame(2, (int) $summary->getCell('C24')->getCalculatedValue());
        $this->assertEqualsWithDelta(1 / 3, (float) $summary->getCell('D23')->getCalculatedValue(), 0.0001);
        $this->assertEqualsWithDelta(2 / 3, (float) $summary->getCell('D24')->getCalculatedValue(), 0.0001);
        $this->assertSame(2, (int) $summary->getCell('B41')->getCalculatedValue());
        $this->assertSame(1, (int) $summary->getCell('B43')->getCalculatedValue());
        $this->assertSame(1, (int) $summary->getCell('C50')->getCalculatedValue());
        $this->assertSame(1, (int) $summary->getCell('C51')->getCalculatedValue());
        $this->assertSame(0, (int) $summary->getCell('C52')->getCalculatedValue());
        $this->assertEqualsWithDelta(0.5, (float) $summary->getCell('D50')->getCalculatedValue(), 0.0001);
        $this->assertEqualsWithDelta(4.5, (float) $summary->getCell('E50')->getCalculatedValue(), 0.0001);
        $this->assertSame('Outstanding', $summary->getCell('F50')->getCalculatedValue());
        $this->assertSame('N/A', $summary->getCell('E56')->getCalculatedValue());
        $this->assertSame('No Responses', $summary->getCell('F56')->getCalculatedValue());
        $this->assertSame(0, (int) $summary->getCell('C56')->getCalculatedValue());
        $this->assertSame(1, (int) $summary->getCell('C63')->getCalculatedValue());
        $this->assertStringContainsString('No Responses', (string) $summary->getCell('C5')->getValue());
        $this->assertSame(2, (int) $summary->getCell('B107')->getCalculatedValue());
        $this->assertSame(1, (int) $summary->getCell('B108')->getCalculatedValue());
        $this->assertEqualsWithDelta(2 / 3, (float) $summary->getCell('C107')->getCalculatedValue(), 0.0001);
        $this->assertEqualsWithDelta(1 / 3, (float) $summary->getCell('C108')->getCalculatedValue(), 0.0001);
        $pdfResponse = $this->get("/api/admin/reports/evaluation-summary.pdf?event_id={$event->id}")->assertOk();
        $this->assertStringStartsWith('%PDF', $pdfResponse->streamedContent());
        $this->assertSame('A1:F108', $summary->getPageSetup()->getPrintArea());
        foreach ($summary->getCellCollection()->getCoordinates() as $coordinate) {
            $value = $summary->getCell($coordinate)->getValue();
            $this->assertFalse(is_string($value) && str_starts_with($value, '='), "Unexpected formula at {$coordinate}");
            $this->assertFalse(is_string($value) && preg_match('/#(?:REF!|VALUE!|DIV\/0!)/', $value) === 1, "Formula error at {$coordinate}");
        }
        $workbook->disconnectWorksheets();
        unset($workbook, $summary, $raw);
        gc_collect_cycles();
    }

    private function question(Event $event, string $text, array $options, int $order): EvaluationQuestion
    {
        return EvaluationQuestion::create([
            'event_id' => $event->id,
            'question' => $text,
            'type' => 'choice',
            'options' => $options,
            'allow_other' => false,
            'required' => true,
            'is_active' => true,
            'sort_order' => $order,
        ]);
    }

    private function evaluation(Event $event, string $affiliation, array $answers): void
    {
        $participant = Participant::create([
            'event_id' => $event->id,
            'participant_code' => 'WB' . fake()->unique()->numerify('######'),
            'sector' => $affiliation,
            'name' => 'Workbook Respondent',
            'contact_number' => '09123456789',
        ]);
        $evaluation = Evaluation::create([
            'participant_id' => $participant->id,
            'privacy_consent_at' => now(),
        ]);
        foreach ($answers as $questionId => $answer) {
            EvaluationAnswer::create([
                'evaluation_id' => $evaluation->id,
                'evaluation_question_id' => $questionId,
                'answer' => is_array($answer) ? json_encode($answer) : $answer,
            ]);
        }
    }
}
