<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{
    Booth,
    Event,
    EventDay,
    Participant,
    PrizeRelease
};

use DateTimeInterface;

use Illuminate\Http\Request;
use Illuminate\Support\Collection;

use PhpOffice\PhpSpreadsheet\Spreadsheet;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

use PhpOffice\PhpSpreadsheet\Writer\Xlsx;


class ReportController extends Controller
{
    /**
     * Download report.
     *
     * Supported formats:
     *
     * xlsx
     * pdf
     */
    public function download(
        Request $request,
        string $report,
        string $format
    ) {
        $eventId =
            (int) $request->query(
                'event_id'
            )
            ?: (
                Event::where(
                    'status',
                    'active'
                )->value('id')
                ?? 0
            );


        $eventDay =
            $this->resolveEventDayFilter(
                $request,
                $eventId
            );


        $filters = [
            'booth_id' =>
                $request->filled(
                    'booth_id'
                )
                    ? (int)
                    $request->query(
                        'booth_id'
                    )
                    : null,

            'zone' =>
                $request->query(
                    'zone'
                )
                ?: null,

            'category' =>
                $request->query(
                    'category'
                )
                ?: null,

            'completion_status' =>
                $request->query(
                    'completion_status'
                )
                ?: null,

            'prize_status' =>
                $request->query(
                    'prize_status'
                )
                ?: null,
        ];


        /*
        |--------------------------------------------------------------------------
        | Build Report Rows
        |--------------------------------------------------------------------------
        */

        $rows =
            match ($report) {

                'participants' =>
                    $this->participantsReport(
                        $eventId,
                        $eventDay,
                        $filters
                    ),

                'booths' =>
                    $this->boothVisitsReport(
                        $eventId,
                        $eventDay,
                        $filters
                    ),

                'booth-summary' =>
                    $this->boothSummaryReport(
                        $eventId,
                        $filters
                    ),

                'prize-release' =>
                    $this->prizeReleaseReport(
                        $eventId,
                        $eventDay,
                        $filters
                    ),

                'daily-summary' =>
                    $this->dailySummaryReport(
                        $eventId
                    ),

                default =>
                    throw new \InvalidArgumentException(
                        "Unknown or unavailable report type: {$report}."
                    ),
            };


        /*
        |--------------------------------------------------------------------------
        | Report Heading
        |--------------------------------------------------------------------------
        */

        $heading =
            strtoupper(
                str_replace(
                    '-',
                    ' ',
                    $report
                )
            )
            . ' REPORT';


        if ($eventDay) {
            $heading .=
                ' - DAY '
                . $eventDay->day_number;
        }


        $event =
            Event::find(
                $eventId
            );


        /*
        |--------------------------------------------------------------------------
        | Excel
        |--------------------------------------------------------------------------
        */

        if ($format === 'xlsx') {

            return $this->downloadExcel(
                $report,
                $heading,
                $event,
                $eventDay,
                $rows
            );
        }


        /*
        |--------------------------------------------------------------------------
        | PDF
        |--------------------------------------------------------------------------
        */

        if ($format === 'pdf') {

            $html =
                $this->renderPdfHtml(
                    $heading,
                    $event,
                    $eventDay,
                    $rows
                );


            return \Barryvdh\DomPDF\Facade\Pdf::loadHTML(
                $html
            )
                ->setPaper(
                    'a4',
                    'landscape'
                )
                ->download(
                    "{$report}.pdf"
                );
        }


        abort(
            404,
            'Unsupported report format.'
        );
    }


    /**
     * Booth filter options.
     */
    public function filterOptions(
        Request $request
    ) {
        $eventId =
            (int) $request->query(
                'event_id'
            )
            ?: (
                Event::where(
                    'status',
                    'active'
                )->value('id')
                ?? 0
            );


        $booths =
            Booth::where(
                'event_id',
                $eventId
            )
                ->orderBy(
                    'booth_name'
                )
                ->get([
                    'id',
                    'booth_name',
                    'zone',
                    'category',
                ]);


        return response()->json([
            'booths' =>
                $booths,

            'zones' =>
                Booth::allowedZones(),

            'categories' =>
                Booth::allowedCategories(),

            'completion_statuses' => [
                'completed',
                'in_progress',
            ],

            'prize_statuses' => [
                PrizeRelease::STATUS_RELEASED,
                PrizeRelease::STATUS_NOT_RELEASED,
            ],
        ]);
    }


    /**
     * Resolve selected Event Day.
     */
    private function resolveEventDayFilter(
        Request $request,
        int $eventId
    ): ?EventDay {

        if (
            $request->filled(
                'event_day_id'
            )
        ) {

            return EventDay::where(
                'event_id',
                $eventId
            )
                ->find(
                    (int)
                    $request->query(
                        'event_day_id'
                    )
                );
        }


        if (
            $request->filled('day')
            &&
            $request->query('day')
                !== 'all'
        ) {

            return EventDay::where(
                'event_id',
                $eventId
            )
                ->where(
                    'day_number',
                    (int)
                    $request->query(
                        'day'
                    )
                )
                ->first();
        }


        return null;
    }


    /*
    |--------------------------------------------------------------------------
    | Participants Report
    |--------------------------------------------------------------------------
    */

    private function participantsReport(
        int $eventId,
        ?EventDay $eventDay,
        array $filters
    ): Collection {

        return Participant::where(
            'event_id',
            $eventId
        )
            ->when(
                $eventDay,

                fn ($query) =>
                    $query->where(
                        'registered_event_day_id',
                        $eventDay->id
                    )
            )
            ->with(
                'bingoCard.boothAssignments',
                'registeredEventDay'
            )
            ->get()
            ->map(
                function (
                    Participant $participant
                ) {

                    $total =
                        $participant
                            ->bingoCard
                            ?->boothAssignments
                            ->count()
                        ?? 0;


                    $completed =
                        $participant
                            ->bingoCard
                            ?->boothAssignments
                            ->where(
                                'status',
                                'completed'
                            )
                            ->count()
                        ?? 0;


                    $completionStatus =
                        (
                            $total > 0
                            &&
                            $completed >= $total
                        )
                            ? 'completed'
                            : 'in_progress';


                    return [
                        'Participant Code' =>
                            $participant
                                ->participant_code,

                        'Participant ID' =>
                            $participant->id,

                        'Event Day' =>
                            $participant
                                ->registeredEventDay
                                ?->day_number,

                        'Registered' =>
                            $participant
                                ->created_at,

                        'Device Status' =>
                            $participant
                                ->device()
                                ->exists()
                                    ? 'Recognized'
                                    : 'Unknown',

                        'Completed' =>
                            $completed,

                        'Total' =>
                            $total,

                        '_completion_status' =>
                            $completionStatus,

                        'Completion Status' =>
                            $completionStatus
                                === 'completed'
                                    ? 'Completed'
                                    : 'In Progress',
                    ];
                }
            )
            ->when(
                $filters[
                    'completion_status'
                ],

                fn ($rows) =>
                    $rows->where(
                        '_completion_status',
                        $filters[
                            'completion_status'
                        ]
                    )
            )
            ->map(
                fn ($row) =>
                    collect(
                        $row
                    )
                        ->except(
                            '_completion_status'
                        )
                        ->all()
            )
            ->values();
    }


    /*
    |--------------------------------------------------------------------------
    | Booth Visits Report
    |--------------------------------------------------------------------------
    */

    private function boothVisitsReport(
        int $eventId,
        ?EventDay $eventDay,
        array $filters
    ): Collection {

        return \DB::table(
            'bingo_card_booths'
        )
            ->join(
                'bingo_cards',
                'bingo_cards.id',
                '=',
                'bingo_card_booths.bingo_card_id'
            )
            ->join(
                'participants',
                'participants.id',
                '=',
                'bingo_cards.participant_id'
            )
            ->join(
                'booths',
                'booths.id',
                '=',
                'bingo_card_booths.booth_id'
            )
            ->where(
                'participants.event_id',
                $eventId
            )
            ->where(
                'bingo_card_booths.status',
                'completed'
            )
            ->when(
                $eventDay,

                fn ($query) =>
                    $query->where(
                        'bingo_card_booths.event_day_id',
                        $eventDay->id
                    )
            )
            ->when(
                $filters['booth_id'],

                fn ($query) =>
                    $query->where(
                        'booths.id',
                        $filters['booth_id']
                    )
            )
            ->when(
                $filters['zone'],

                fn ($query) =>
                    $query->where(
                        'booths.zone',
                        $filters['zone']
                    )
            )
            ->when(
                $filters['category'],

                fn ($query) =>
                    $query->where(
                        'booths.category',
                        $filters['category']
                    )
            )
            ->select(
                'participants.participant_code',
                'booths.booth_name',
                'booths.zone',
                'booths.category',
                'bingo_card_booths.completed_at',
                'bingo_card_booths.event_day_id'
            )
            ->get()
            ->map(
                fn ($row) => [

                    'Participant Code' =>
                        $row
                            ->participant_code,

                    'Booth' =>
                        $row
                            ->booth_name,

                    'Zone' =>
                        $row
                            ->zone,

                    'Category' =>
                        $row
                            ->category,

                    'Completion Timestamp' =>
                        $row
                            ->completed_at,

                    'Event Day' =>
                        $row
                            ->event_day_id,
                ]
            );
    }


    /*
    |--------------------------------------------------------------------------
    | Booth Summary Report
    |--------------------------------------------------------------------------
    */

    private function boothSummaryReport(
        int $eventId,
        array $filters
    ): Collection {

        return Booth::where(
            'event_id',
            $eventId
        )
            ->when(
                $filters['booth_id'],

                fn ($query) =>
                    $query->where(
                        'id',
                        $filters['booth_id']
                    )
            )
            ->when(
                $filters['zone'],

                fn ($query) =>
                    $query->where(
                        'zone',
                        $filters['zone']
                    )
            )
            ->when(
                $filters['category'],

                fn ($query) =>
                    $query->where(
                        'category',
                        $filters['category']
                    )
            )
            ->withCount([
                'bingoCardBooths as total_assigned',

                'bingoCardBooths as total_completed' =>
                    fn ($query) =>
                        $query->where(
                            'status',
                            'completed'
                        ),
            ])
            ->get()
            ->map(
                fn ($booth) => [

                    'Booth Name' =>
                        $booth
                            ->booth_name,

                    'Zone' =>
                        $booth
                            ->zone,

                    'Category' =>
                        $booth
                            ->category,

                    'Total Assigned' =>
                        $booth
                            ->total_assigned,

                    'Total Completed' =>
                        $booth
                            ->total_completed,

                    'Completion %' =>
                        $booth
                            ->total_assigned > 0

                            ? round(
                                (
                                    $booth
                                        ->total_completed
                                    /
                                    $booth
                                        ->total_assigned
                                )
                                * 100,
                                1
                            )
                            . '%'

                            : '0%',
                ]
            );
    }


    /*
    |--------------------------------------------------------------------------
    | Prize Release Report
    |--------------------------------------------------------------------------
    */

    private function prizeReleaseReport(
        int $eventId,
        ?EventDay $eventDay,
        array $filters
    ): Collection {

        return PrizeRelease::where(
            'event_id',
            $eventId
        )
            ->when(
                $eventDay,

                fn ($query) =>
                    $query->where(
                        'event_day_id',
                        $eventDay->id
                    )
            )
            ->when(
                $filters[
                    'prize_status'
                ],

                fn ($query) =>
                    $query->where(
                        'status',
                        $filters[
                            'prize_status'
                        ]
                    )
            )
            ->with(
                'participant',
                'releasedBy',
                'eventDay'
            )
            ->get()
            ->map(
                fn (
                    PrizeRelease $release
                ) => [

                    'Participant Code' =>
                        $release
                            ->participant
                            ?->participant_code,

                    'Prize' =>
                        $release
                            ->prize_name
                        ?? 'No Prize',

                    'Prize Status' =>
                        $release
                            ->status,

                    'Released Timestamp' =>
                        $release
                            ->released_at,

                    'Admin' =>
                        $release
                            ->releasedBy
                            ?->name,

                    'Event Day' =>
                        $release
                            ->eventDay
                            ?->day_number,
                ]
            );
    }


    /*
    |--------------------------------------------------------------------------
    | Daily Summary
    |--------------------------------------------------------------------------
    */

    private function dailySummaryReport(
        int $eventId
    ): Collection {

        $days =
            EventDay::where(
                'event_id',
                $eventId
            )
                ->orderBy(
                    'day_number'
                )
                ->get();


        return $days->map(
            function (
                EventDay $day
            ) {

                return [

                    'Day' =>
                        $day
                            ->day_number,

                    'Status' =>
                        $day
                            ->status,

                    'Participants' =>
                        Participant::where(
                            'registered_event_day_id',
                            $day->id
                        )->count(),

                    'Booth Visits' =>
                        \DB::table(
                            'bingo_card_booths'
                        )
                            ->where(
                                'event_day_id',
                                $day->id
                            )
                            ->where(
                                'status',
                                'completed'
                            )
                            ->count(),

                    'Prizes Released' =>
                        PrizeRelease::where(
                            'event_day_id',
                            $day->id
                        )
                            ->where(
                                'status',
                                PrizeRelease::STATUS_RELEASED
                            )
                            ->count(),
                ];
            }
        );
    }


    /*
    |--------------------------------------------------------------------------
    | Excel Export
    |--------------------------------------------------------------------------
    */

    private function downloadExcel(
        string $report,
        string $heading,
        ?Event $event,
        ?EventDay $eventDay,
        Collection $rows
    ) {
        $spreadsheet =
            new Spreadsheet();


        $sheet =
            $spreadsheet
                ->getActiveSheet();


        /*
         * Worksheet name.
         */
        $sheetName =
            substr(
                ucwords(
                    str_replace(
                        '-',
                        ' ',
                        $report
                    )
                ),
                0,
                31
            );


        $sheet->setTitle(
            $sheetName
        );


        /*
         * Determine number of columns.
         */
        $headers =
            $rows->isNotEmpty()
                ? array_keys(
                    $rows->first()
                )
                : [
                    'No Data',
                ];


        $columnCount =
            count(
                $headers
            );


        $lastColumn =
            Coordinate::stringFromColumnIndex(
                $columnCount
            );


        /*
        |--------------------------------------------------------------------------
        | Row 1 - Report Heading
        |--------------------------------------------------------------------------
        */

        $sheet->mergeCells(
            "A1:{$lastColumn}1"
        );


        $sheet->setCellValue(
            'A1',
            $heading
        );


        $sheet
            ->getStyle(
                "A1:{$lastColumn}1"
            )
            ->applyFromArray([
                'font' => [
                    'bold' =>
                        true,

                    'size' =>
                        16,

                    'color' => [
                        'rgb' =>
                            '671113',
                    ],
                ],

                'alignment' => [
                    'horizontal' =>
                        Alignment::HORIZONTAL_LEFT,

                    'vertical' =>
                        Alignment::VERTICAL_CENTER,
                ],

                'borders' => [
                    'bottom' => [
                        'borderStyle' =>
                            Border::BORDER_THICK,

                        'color' => [
                            'rgb' =>
                                '9C2424',
                        ],
                    ],
                ],
            ]);


        $sheet
            ->getRowDimension(
                1
            )
            ->setRowHeight(
                30
            );


        /*
        |--------------------------------------------------------------------------
        | Row 2 - Event Metadata
        |--------------------------------------------------------------------------
        */

        $sheet->mergeCells(
            "A2:{$lastColumn}2"
        );


        $dayLabel =
            $eventDay
                ? 'Day '
                    . $eventDay
                        ->day_number

                : 'All Days';


        $meta =
            'Event: '
            . (
                $event?->name
                ?? 'N/A'
            )
            . ' | '
            . $dayLabel
            . ' | Generated: '
            . now()->format(
                'd M Y, g:i A'
            );


        $sheet->setCellValue(
            'A2',
            $meta
        );


        $sheet
            ->getStyle(
                "A2:{$lastColumn}2"
            )
            ->applyFromArray([
                'font' => [
                    'size' =>
                        10,

                    'color' => [
                        'rgb' =>
                            '6D625B',
                    ],
                ],

                'alignment' => [
                    'vertical' =>
                        Alignment::VERTICAL_CENTER,
                ],
            ]);


        /*
         * Row 3 = spacer.
         */
        $sheet
            ->getRowDimension(
                3
            )
            ->setRowHeight(
                8
            );


        /*
        |--------------------------------------------------------------------------
        | Row 4 - Table Header
        |--------------------------------------------------------------------------
        */

        $headerRow =
            4;


        foreach (
            $headers
            as $index => $header
        ) {

            $column =
                Coordinate::stringFromColumnIndex(
                    $index + 1
                );


            $sheet->setCellValue(
                "{$column}{$headerRow}",
                $header
            );
        }


        $headerRange =
            "A{$headerRow}:{$lastColumn}{$headerRow}";


        $sheet
            ->getStyle(
                $headerRange
            )
            ->applyFromArray([
                'font' => [
                    'bold' =>
                        true,

                    'color' => [
                        'rgb' =>
                            'FFFFFF',
                    ],

                    'size' =>
                        10,
                ],

                'fill' => [
                    'fillType' =>
                        Fill::FILL_SOLID,

                    'startColor' => [
                        'rgb' =>
                            '9C2424',
                    ],
                ],

                'alignment' => [
                    'horizontal' =>
                        Alignment::HORIZONTAL_LEFT,

                    'vertical' =>
                        Alignment::VERTICAL_CENTER,

                    'wrapText' =>
                        true,
                ],

                'borders' => [
                    'allBorders' => [
                        'borderStyle' =>
                            Border::BORDER_THIN,

                        'color' => [
                            'rgb' =>
                                '7A1419',
                        ],
                    ],
                ],
            ]);


        $sheet
            ->getRowDimension(
                $headerRow
            )
            ->setRowHeight(
                24
            );


        /*
        |--------------------------------------------------------------------------
        | Data Rows
        |--------------------------------------------------------------------------
        */

        $currentRow =
            5;


        if ($rows->isNotEmpty()) {

            foreach (
                $rows as $rowIndex => $row
            ) {

                $columnIndex =
                    1;


                foreach (
                    $row as $value
                ) {

                    $column =
                        Coordinate::stringFromColumnIndex(
                            $columnIndex
                        );


                    $sheet->setCellValue(
                        "{$column}{$currentRow}",
                        $this->excelValue(
                            $value
                        )
                    );


                    $columnIndex++;
                }


                /*
                 * Cream alternating rows.
                 */
                if (
                    $rowIndex % 2 === 1
                ) {

                    $sheet
                        ->getStyle(
                            "A{$currentRow}:{$lastColumn}{$currentRow}"
                        )
                        ->getFill()
                        ->setFillType(
                            Fill::FILL_SOLID
                        )
                        ->getStartColor()
                        ->setRGB(
                            'FFF8EE'
                        );
                }


                $currentRow++;
            }

        } else {

            $sheet->mergeCells(
                "A5:{$lastColumn}5"
            );


            $sheet->setCellValue(
                'A5',
                'No records found for the selected filters.'
            );


            $sheet
                ->getStyle(
                    "A5:{$lastColumn}5"
                )
                ->getAlignment()
                ->setHorizontal(
                    Alignment::HORIZONTAL_CENTER
                );


            $currentRow =
                6;
        }


        $lastDataRow =
            max(
                5,
                $currentRow - 1
            );


        /*
        |--------------------------------------------------------------------------
        | Table Borders
        |--------------------------------------------------------------------------
        */

        $tableRange =
            "A{$headerRow}:{$lastColumn}{$lastDataRow}";


        $sheet
            ->getStyle(
                $tableRange
            )
            ->getBorders()
            ->getAllBorders()
            ->setBorderStyle(
                Border::BORDER_THIN
            )
            ->getColor()
            ->setRGB(
                'DDD6CC'
            );


        /*
         * Align all data vertically.
         */
        $sheet
            ->getStyle(
                "A5:{$lastColumn}{$lastDataRow}"
            )
            ->getAlignment()
            ->setVertical(
                Alignment::VERTICAL_CENTER
            )
            ->setWrapText(
                true
            );


        /*
        |--------------------------------------------------------------------------
        | Excel Table Features
        |--------------------------------------------------------------------------
        */

        /*
         * Enable filtering on the actual table.
         */
        $sheet->setAutoFilter(
            $headerRange
        );


        /*
         * Keep table header visible while scrolling.
         */
        $sheet->freezePane(
            'A5'
        );


        /*
        |--------------------------------------------------------------------------
        | Column Widths
        |--------------------------------------------------------------------------
        */

        for (
            $i = 1;
            $i <= $columnCount;
            $i++
        ) {

            $column =
                Coordinate::stringFromColumnIndex(
                    $i
                );


            $sheet
                ->getColumnDimension(
                    $column
                )
                ->setAutoSize(
                    true
                );
        }


        /*
        |--------------------------------------------------------------------------
        | Page Setup
        |--------------------------------------------------------------------------
        */

        $sheet
            ->getPageSetup()
            ->setOrientation(
                $columnCount > 5
                    ? \PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE
                    : \PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_PORTRAIT
            );


        $sheet
            ->getPageSetup()
            ->setPaperSize(
                \PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::PAPERSIZE_A4
            );


        $sheet
            ->getPageSetup()
            ->setFitToWidth(
                1
            );


        $sheet
            ->getPageSetup()
            ->setFitToHeight(
                0
            );


        /*
         * Repeat table heading when printing.
         */
        $sheet
            ->getPageSetup()
            ->setRowsToRepeatAtTopByStartAndEnd(
                4,
                4
            );


        /*
         * Print margins.
         */
        $sheet
            ->getPageMargins()
            ->setTop(
                0.5
            );

        $sheet
            ->getPageMargins()
            ->setBottom(
                0.5
            );

        $sheet
            ->getPageMargins()
            ->setLeft(
                0.4
            );

        $sheet
            ->getPageMargins()
            ->setRight(
                0.4
            );


        /*
        |--------------------------------------------------------------------------
        | Create XLSX File
        |--------------------------------------------------------------------------
        */

        $writer =
            new Xlsx(
                $spreadsheet
            );


        $tempFile =
            tempnam(
                sys_get_temp_dir(),
                'rstw_report_'
            );


        $writer->save(
            $tempFile
        );


        /*
         * Free memory before response.
         */
        $spreadsheet
            ->disconnectWorksheets();


        unset(
            $spreadsheet
        );


        return response()
            ->download(
                $tempFile,
                "{$report}.xlsx",
                [
                    'Content-Type' =>
                        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                ]
            )
            ->deleteFileAfterSend(
                true
            );
    }


    /**
     * Convert values safely for Excel.
     */
    private function excelValue(
        mixed $value
    ): mixed {

        if ($value === null) {
            return '';
        }


        if (
            $value
            instanceof DateTimeInterface
        ) {

            return $value->format(
                'Y-m-d H:i:s'
            );
        }


        if (
            $value instanceof \Stringable
        ) {

            return (string) $value;
        }


        return $value;
    }


    /*
    |--------------------------------------------------------------------------
    | PDF
    |--------------------------------------------------------------------------
    */

    private function renderPdfHtml(
        string $heading,
        ?Event $event,
        ?EventDay $eventDay,
        Collection $rows
    ): string {

        $html =
            '<html>'
            . '<head>'
            . '<style>'

            . 'body{'
            . 'font-family:Arial,sans-serif;'
            . 'font-size:12px;'
            . 'color:#1a1a1a;'
            . '}'

            . 'h1{'
            . 'font-size:18px;'
            . 'color:#671113;'
            . 'border-bottom:3px solid #9C2424;'
            . 'padding-bottom:6px;'
            . '}'

            . '.meta{'
            . 'color:#555;'
            . 'margin-bottom:14px;'
            . 'font-size:11px;'
            . '}'

            . 'table{'
            . 'border-collapse:collapse;'
            . 'width:100%;'
            . '}'

            . 'th{'
            . 'background:#9C2424;'
            . 'color:#fff;'
            . 'text-align:left;'
            . 'padding:6px;'
            . 'font-size:11px;'
            . '}'

            . 'td{'
            . 'border:1px solid #ddd;'
            . 'padding:6px;'
            . 'font-size:11px;'
            . '}'

            . 'tbody tr:nth-child(even){'
            . 'background:#FFF8EE;'
            . '}'

            . '</style>'
            . '</head>'

            . '<body>'

            . '<h1>'
            . e(
                $heading
            )
            . '</h1>'

            . '<div class="meta">'

            . 'Event: '
            . e(
                $event?->name
                ?? 'N/A'
            )

            . (
                $eventDay

                    ? ' &middot; Day '
                        . e(
                            (string)
                            $eventDay
                                ->day_number
                        )

                    : ' &middot; All Days'
            )

            . ' &middot; Generated: '
            . e(
                now()->format(
                    'd M Y, g:i A'
                )
            )

            . '</div>'

            . '<table>';


        if ($rows->isNotEmpty()) {

            $html .=
                '<thead><tr>';


            foreach (
                array_keys(
                    $rows->first()
                )
                as $header
            ) {

                $html .=
                    '<th>'
                    . e(
                        $header
                    )
                    . '</th>';
            }


            $html .=
                '</tr></thead>'
                . '<tbody>';


            foreach (
                $rows as $row
            ) {

                $html .=
                    '<tr>';


                foreach (
                    $row as $value
                ) {

                    $html .=
                        '<td>'
                        . e(
                            (string)
                            $value
                        )
                        . '</td>';
                }


                $html .=
                    '</tr>';
            }


            $html .=
                '</tbody>';

        } else {

            $html .=
                '<tbody>'
                . '<tr>'
                . '<td>No records found.</td>'
                . '</tr>'
                . '</tbody>';
        }


        return
            $html
            . '</table>'
            . '</body>'
            . '</html>';
    }
}