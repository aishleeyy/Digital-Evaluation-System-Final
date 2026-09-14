<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\ReportController;
use App\Models\Event;
use App\Models\EventDay;
use App\Models\Participant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PhpOffice\PhpSpreadsheet\IOFactory;
use ReflectionMethod;
use Tests\TestCase;

class ParticipantReportExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_participant_id_is_absent_from_excel_and_pdf_reports(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $event = Event::create([
            'name' => 'Participant Report Test',
            'venue' => 'Test Venue',
            'start_date' => '2026-08-29',
            'end_date' => '2026-08-29',
            'status' => 'active',
        ]);
        $eventDay = EventDay::create([
            'event_id' => $event->id,
            'day_number' => 1,
            'event_date' => '2026-08-29',
            'status' => EventDay::STATUS_OPEN,
        ]);

        Participant::create([
            'event_id' => $event->id,
            'registered_event_day_id' => $eventDay->id,
            'participant_code' => 'REPORT01',
        ]);

        Sanctum::actingAs($admin);

        $excelResponse = $this->get(
            "/api/admin/reports/participants.xlsx?event_id={$event->id}"
        )->assertOk();

        $workbook = IOFactory::load(
            $excelResponse->baseResponse->getFile()->getPathname()
        );
        $headers = $workbook
            ->getActiveSheet()
            ->rangeToArray('A4:E4')[0];

        $this->assertSame([
            'Participant Code',
            'Event Day',
            'Registered',
            'Booth Progress',
            'Completion Status',
        ], $headers);
        $this->assertNotContains('Participant ID', $headers);

        $controller = app(ReportController::class);
        $rowsMethod = new ReflectionMethod(
            ReportController::class,
            'participantsReport'
        );
        $rows = $rowsMethod->invoke(
            $controller,
            $event->id,
            null,
            ['completion_status' => null]
        );
        $pdfMethod = new ReflectionMethod(
            ReportController::class,
            'renderPdfHtml'
        );
        $pdfHtml = $pdfMethod->invoke(
            $controller,
            'PARTICIPANTS REPORT',
            $event,
            null,
            $rows
        );

        $this->assertStringNotContainsString('Participant ID', $pdfHtml);
        $this->assertStringContainsString('Participant Code', $pdfHtml);

        $this->get(
            "/api/admin/reports/participants.pdf?event_id={$event->id}"
        )
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }
}
