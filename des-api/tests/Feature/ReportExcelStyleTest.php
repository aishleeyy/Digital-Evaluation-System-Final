<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Participant;
use App\Models\User;
use App\Http\Controllers\Api\ReportController;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PhpOffice\PhpSpreadsheet\IOFactory;
use ReflectionMethod;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;

class ReportExcelStyleTest extends TestCase
{
    use RefreshDatabase;

    public function test_participant_report_marks_bypassed_and_plan_b_progress_correctly(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $event = $this->event();
        Participant::create([
            'event_id' => $event->id,
            'participant_code' => 'BYPASS1',
            'evaluation_bypass_granted_at' => now(),
        ]);
        Participant::create([
            'event_id' => $event->id,
            'participant_code' => 'PLANB1',
            'is_plan_b' => true,
        ]);
        Sanctum::actingAs($admin);

        $response = $this->get("/api/admin/reports/participants.xlsx?event_id={$event->id}&completion_status=in_progress")->assertOk();
        $sheet = IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet();
        $progress = collect($sheet->rangeToArray('A5:E6'))->mapWithKeys(fn ($row) => [$row[0] => $row[3]]);
        $this->assertSame('Bypassed', $progress->get('BYPASS1'));
        $this->assertSame('N/A', $progress->get('PLANB1'));
        $this->assertSame('In Progress', $sheet->getCell('E5')->getValue());
        $this->assertStringContainsString('Status: In Progress', $sheet->getCell('A2')->getValue());
        $sheet->getParent()->disconnectWorksheets();
        unset($sheet, $progress);
        gc_collect_cycles();
    }

    public function test_all_six_reports_use_the_approved_workbook_style_and_show_report_scope(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $event = $this->event();
        Sanctum::actingAs($admin);

        $reports = [
            'activity-log' => ['Activity Log', 'A4'],
            'participants' => ['Participants', 'A4'],
            'booths' => ['Booth Visits', 'A4'],
            'booth-summary' => ['Booth Summary', 'A4'],
            'prize-release' => ['Prize Release', 'A4'],
            'evaluation-summary' => ['Evaluation Summary', 'A49'],
        ];

        foreach ($reports as $key => [$sheetName, $headerCell]) {
            $response = $this->get("/api/admin/reports/{$key}.xlsx?event_id={$event->id}")->assertOk();
            if ($response->baseResponse instanceof StreamedResponse) {
                $path = tempnam(sys_get_temp_dir(), 'rstw-report-');
                file_put_contents($path, $response->streamedContent());
            } else {
                $path = $response->baseResponse->getFile()->getPathname();
            }

            $workbook = IOFactory::load($path);
            $sheet = $workbook->getActiveSheet();
            $expectedSheets = $key === 'evaluation-summary'
                ? ['Evaluation Summary', 'Raw Responses', 'Reference Lists']
                : [$sheetName];
            $this->assertSame($expectedSheets, $workbook->getSheetNames());
            $this->assertSame('17365D', $sheet->getStyle('A1')->getFill()->getStartColor()->getRGB());
            $this->assertStringContainsString('Report Scope: All Days', (string) $sheet->getCell('A2')->getValue());
            $this->assertSame('D9EAF7', $sheet->getStyle($headerCell)->getFill()->getStartColor()->getRGB());

            $workbook->disconnectWorksheets();
            unset($workbook, $sheet);
            gc_collect_cycles();
            if ($response->baseResponse instanceof StreamedResponse && is_file($path)) {
                @unlink($path);
            }
        }
    }

    public function test_generic_pdf_uses_the_approved_blue_workbook_visual_style(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $event = $this->event();
        Sanctum::actingAs($admin);
        $renderer = new ReflectionMethod(ReportController::class, 'renderPdfHtml');
        $html = $renderer->invoke(
            app(ReportController::class),
            'PARTICIPANTS REPORT',
            $event,
            null,
            collect([['Participant Code' => 'TEST01', 'Booth Progress' => 'Bypassed']]),
            'participants',
            []
        );

        $this->assertStringContainsString('2026 CENTRAL LUZON RSTW — PARTICIPANTS REPORT', $html);
        $this->assertStringContainsString('background:#17365D', $html);
        $this->assertStringContainsString('background:#D9EAF7', $html);
        $this->assertStringContainsString('font-family:Carlito,Calibri,Arial,sans-serif', $html);
        $this->assertStringContainsString('Report Scope: All Days', $html);
        $this->assertStringContainsString('Bypassed', $html);

        $pdfResponse = $this->get("/api/admin/reports/participants.pdf?event_id={$event->id}")->assertOk();
        $this->assertStringStartsWith('%PDF', $pdfResponse->getContent());
    }

    private function event(): Event
    {
        return Event::create([
            'name' => 'DOST RSTW 2026 Central Luzon',
            'venue' => 'Test Venue',
            'start_date' => '2026-10-01',
            'end_date' => '2026-10-05',
            'status' => 'active',
        ]);
    }
}
