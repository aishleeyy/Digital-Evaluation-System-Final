<?php

namespace App\Http\Controllers\Api;

use Illuminate\Support\Facades\DB;

use App\Http\Controllers\Controller;
use App\Models\{
    Booth,
    Event,
    EventDay,
    Evaluation,
    EvaluationQuestion,
    Participant,
    PrizeRelease
};

use DateTimeInterface;

use Illuminate\Http\Request;
use Illuminate\Support\Collection;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\IOFactory;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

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
            'evaluation_question_id' => $request->filled('evaluation_question_id') ? (int) $request->query('evaluation_question_id') : null,
            'evaluation_rating' => $request->query('evaluation_rating') ?: null,
        ];

        if ($report === 'evaluation-summary' && $format === 'xlsx') {
            return $this->downloadEvaluationSummaryWorkbook($eventId, $eventDay, $filters);
        }

        if ($report === 'evaluation-summary' && $format === 'pdf') {
            return $this->downloadEvaluationSummaryPdf($eventId, $eventDay, $filters);
        }

        if ($report === 'evaluation-feedback') {
            $feedback = $this->evaluationFeedbackReport($eventId, $eventDay, $filters);

            if ($format === 'xlsx') {
                return $this->downloadEvaluationFeedbackWorkbook($eventId, $eventDay, $feedback);
            }

            if ($format === 'pdf') {
                $html = $this->renderEvaluationFeedbackPdfHtml($eventId, $eventDay, $feedback);
                return \Barryvdh\DomPDF\Facade\Pdf::loadHTML($html)
                    ->setPaper('a4', 'landscape')
                    ->download('evaluation-feedback.pdf');
            }
        }


        /*
        |--------------------------------------------------------------------------
        | Build Report Rows
        |--------------------------------------------------------------------------
        */

        $rows =
            match ($report) {

                'activity-log' => $this->activityReport($eventId, $eventDay),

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

                'evaluation-summary' =>
                    $this->evaluationSummaryReport(
                        $eventId,
                        $eventDay
                    ),

                'evaluation-feedback' =>
                    $this->evaluationFeedbackReport($eventId, $eventDay, $filters),

                'evaluation-responses' =>
                    $this->evaluationResponsesReport(
                        $eventId,
                        $eventDay
                    ),

                default =>
                    throw new \InvalidArgumentException(
                        "Unknown or unavailable report type: {$report}."
                    ),
            };

        $rows = $this->normalizeReportRows($rows, $report);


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
                $rows,
                $filters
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
                    $rows,
                    $report,
                    $filters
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
    private function activityReport(int $eventId, ?EventDay $eventDay)
    {
        return DB::table('activity_logs')
            ->leftJoin('users as actor_admin', 'actor_admin.id', '=', 'activity_logs.admin_id')
            ->select('activity_logs.*', 'actor_admin.name as admin_name')
            ->where(fn ($query) => $query->where('event_id', $eventId)->orWhereNull('event_id'))
            ->when($eventDay, fn ($query) => $query->whereDate('activity_logs.created_at', $eventDay->event_date))
            ->orderBy('activity_logs.id')->get()->map(fn ($row) => [
                'Timestamp' => $row->created_at,
                'Actor' => $row->actor_label ?: ($row->admin_id
                    ? (trim((string) $row->admin_name) ?: 'Admin #'.$row->admin_id)
                    : 'System / actor not recorded'),
                'Action' => $row->action,
                'Record' => $row->subject_type.' #'.$row->subject_id,
                'Before' => $row->before ?? '',
                'After' => $row->after ?? '',
            ]);
    }

    /** Keep a consistent report schema and named columns across every export. */
    private function normalizeReportRows(Collection $rows, string $report): Collection
    {
        $headers = $rows
            ->flatMap(fn ($row) => array_keys((array) $row))
            ->unique()
            ->values();

        if ($headers->isEmpty()) {
            $headers = collect(match ($report) {
                'activity-log' => ['Timestamp', 'Actor', 'Action', 'Record', 'Before', 'After'],
                'participants' => ['Participant Code', 'Event Day', 'Registered', 'Booth Progress', 'Completion Status'],
                'booths' => ['Participant Code', 'Booth', 'Zone', 'Category', 'Completion Timestamp', 'Event Day'],
                'booth-summary' => ['Booth Name', 'Zone', 'Category', 'Total Assigned', 'Total Completed', 'Completion %'],
                'prize-release' => ['Participant Code', 'Prize', 'Prize Status', 'Released Timestamp', 'Admin', 'Event Day'],
                'daily-summary' => ['Day', 'Status', 'Participants', 'Booth Visits', 'Prizes Released'],
                'evaluation-summary' => ['Section', 'Question', 'Type', 'Answer / Response', 'Count', 'Percentage', 'Average Rating'],
                'evaluation-feedback' => ['Section', 'Participant ID', 'Event Day', 'Evaluation Question', 'Rating', 'Written Feedback'],
                'evaluation-responses' => ['Participant Code', 'Participant Name', 'Event Day', 'Submitted At', 'Section', 'Question', 'Type', 'Answer', 'Other Response', 'Remarks', 'Wheel Spun', 'Prize'],
                default => ['Result'],
            });
        }

        if ($rows->isEmpty()) {
            $emptyRow = array_fill_keys($headers->all(), '');
            $emptyRow[$headers->first()] = 'No records found for the selected event and filters.';
            return collect([$emptyRow]);
        }

        return $rows->map(function ($row) use ($headers) {
            $row = (array) $row;
            return $headers->mapWithKeys(
                fn ($header) => [$header => $row[$header] ?? null]
            )->all();
        })->values();
    }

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
            Booth::withTrashed()->where(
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
            'evaluation_questions' => EvaluationQuestion::query()
                ->where('event_id', $eventId)
                ->where('is_active', true)
                ->whereIn('type', ['choice', 'rating'])
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get()
                ->filter(fn (EvaluationQuestion $question) => $question->type === 'rating'
                    || collect($question->options ?? [])->contains(fn ($option) => in_array(
                        mb_strtolower(trim((string) $option)),
                        ['needs improvement', 'poor'],
                        true
                    )))
                ->map(fn (EvaluationQuestion $question) => ['id' => $question->id, 'question' => $question->question])
                ->values(),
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
                function (Participant $participant) {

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

                        'Event Day' =>
                            $this->eventDayLabel(
                                $participant
                                    ->registeredEventDay
                            ),

                        'Registered' =>
                            $participant
                                ->created_at,

                        'Booth Progress' =>
                            $participant->is_plan_b
                                ? 'N/A'
                                : ($participant->evaluation_bypass_granted_at
                                    ? 'Bypassed'
                                    : "{$completed}/{$total}"),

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
            ->leftJoin(
                'event_days',
                'event_days.id',
                '=',
                'bingo_card_booths.event_day_id'
            )
            ->where(
                'participants.event_id',
                $eventId
            )
            ->where(
                'bingo_card_booths.status',
                'completed'
            )
            ->whereNull('bingo_card_booths.completion_source')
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
                'event_days.day_number as event_day_number'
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
                        $row->event_day_number
                            ? 'Day '
                                . $row->event_day_number
                            : '',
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

        return Booth::withTrashed()->where(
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
                        )->whereNull('completion_source'),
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
                        $this->eventDayLabel(
                            $release
                                ->eventDay
                        ),
                ]
            );
    }


    /*
    |--------------------------------------------------------------------------
    | Evaluation Summary
    |--------------------------------------------------------------------------
    */

    private function evaluationSummaryReport(
        int $eventId,
        ?EventDay $eventDay
    ): Collection {

        $evaluations =
            Evaluation::query()
                ->with('answers')
                ->whereHas(
                    'participant',
                    fn ($query) =>
                        $query->where(
                            'event_id',
                            $eventId
                        )
                            ->when(
                                $eventDay,
                                fn ($participantQuery) =>
                                    $participantQuery->where(
                                        'registered_event_day_id',
                                        $eventDay->id
                                    )
                            )
                )
                ->get();

        $evaluationCount = $evaluations->count();
        $answersByQuestion = $evaluations
            ->flatMap(fn (Evaluation $evaluation) => $evaluation->answers)
            ->groupBy('evaluation_question_id');

        // Retired questions with no saved answers are not part of the current
        // evaluation form. Including them creates false "No response" rows.
        $questions = EvaluationQuestion::query()
            ->where('event_id', $eventId)
            ->where(function ($query) use ($evaluations) {
                $query->where('is_active', true);
                if ($evaluations->isNotEmpty()) {
                    $query->orWhereHas('answers', fn ($answerQuery) => $answerQuery->whereIn(
                        'evaluation_id',
                        $evaluations->pluck('id')
                    ));
                }
            })
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->sort(function (EvaluationQuestion $left, EvaluationQuestion $right) {
                return ($this->evaluationSectionOrder($left) <=> $this->evaluationSectionOrder($right))
                    ?: ($left->sort_order <=> $right->sort_order)
                    ?: ($left->id <=> $right->id);
            })->values();


        return $questions
            ->reject(fn (EvaluationQuestion $question) => $question->type === 'text'
                || str_contains(mb_strtolower($question->question), 'comment')
                || str_contains(mb_strtolower($question->question), 'suggestion'))
            ->flatMap(
                function (
                    EvaluationQuestion $question
                ) use (
                    $answersByQuestion,
                    $evaluations,
                    $evaluationCount
                ) {

                    $answers =
                        $answersByQuestion->get(
                            $question->id,
                            collect()
                        );


                    $eligibleEvaluations = $evaluations->filter(
                        fn (Evaluation $evaluation) => !$question->created_at
                            || !$evaluation->created_at
                            || $evaluation->created_at->gte($question->created_at)
                    );
                    $eligibleCount = $eligibleEvaluations->count();
                    $validAnswers = $answers->filter(
                        fn ($answer) => $this->reportAnswer($answer->answer) !== ''
                    );

                    if ($evaluationCount === 0) {
                        return [[
                            'Section' => $this->evaluationSectionLabel($question),
                            'Question' =>
                                $question->question,

                            'Type' =>
                                $this->questionTypeLabel(
                                    $question->type
                                ),

                            'Answer / Response' =>
                                'No evaluation submissions',

                            'Count' =>
                                0,

                            'Percentage' =>
                                null,

                            'Average Rating' =>
                                null,
                        ]];
                    }

                    if ($eligibleCount === 0) {
                        return [[
                            'Section' => $this->evaluationSectionLabel($question),
                            'Question' => $question->question,
                            'Type' => $this->questionTypeLabel($question->type),
                            'Answer / Response' => 'Question added after these submissions',
                            'Count' => 0,
                            'Percentage' => null,
                            'Average Rating' => null,
                        ]];
                    }


                    if ($question->type === 'text') {
                        $responseRows = $validAnswers
                            ->map(
                                fn ($answer) => [
                                    'Section' => $this->evaluationSectionLabel($question),
                                    'Question' =>
                                        $question->question,

                                    'Type' =>
                                        'Text',

                                    'Answer / Response' =>
                                        $this->reportAnswer(
                                            $answer->answer
                                        ),

                                    'Count' =>
                                        1,

                                    'Percentage' => null,

                                    'Average Rating' =>
                                        null,
                                ]
                            );
                        $missing = max(0, $eligibleCount - $validAnswers->count());
                        if ($missing > 0) {
                            $responseRows->push([
                                'Section' => $this->evaluationSectionLabel($question),
                                'Question' => $question->question,
                                'Type' => 'Text',
                                'Answer / Response' => $question->required
                                    ? 'No response recorded'
                                    : 'Not answered (optional)',
                                'Count' => $missing,
                                'Percentage' => null,
                                'Average Rating' => null,
                            ]);
                        }
                        return $responseRows;
                    }


                    $answerValues =
                        $answers
                            ->flatMap(
                                fn ($answer) =>
                                    $this->reportAnswerValues(
                                        $answer->answer
                                    )
                            )
                            ->filter(
                                fn ($answer) =>
                                    $answer !== ''
                            );


                    $respondentCount = $validAnswers->count();


                    $ratingScores =
                        $answerValues
                            ->map(
                                fn ($answer) =>
                                    $this->evaluationRatingScore(
                                        $question,
                                        $answer
                                    )
                            )
                            ->filter(
                                fn ($score) =>
                                    $score !== null
                            );


                    $averageRating =
                        $ratingScores->isNotEmpty()

                            ? round(
                                (float)
                                $ratingScores->average(),
                                2
                            )

                            : null;


                    $responseRows = $answerValues
                        ->countBy()
                        ->sortDesc()
                        ->map(
                            fn (
                                int $count,
                                string $answer
                            ) => [
                                'Section' => $this->evaluationSectionLabel($question),
                                'Question' =>
                                    $question->question,

                                'Type' =>
                                    $this->questionTypeLabel(
                                        $question->type
                                    ),

                                'Answer / Response' =>
                                    $answer,

                                'Count' =>
                                    $count,

                                'Percentage' => $respondentCount > 0
                                    ? $count / $respondentCount
                                    : null,

                                'Average Rating' =>
                                    $averageRating,
                            ]
                        )
                        ->values();

                    $missing = max(0, $eligibleCount - $respondentCount);
                    if ($missing > 0) {
                        $responseRows->push([
                            'Section' => $this->evaluationSectionLabel($question),
                            'Question' => $question->question,
                            'Type' => $this->questionTypeLabel($question->type),
                            'Answer / Response' => $question->required
                                ? 'No response recorded'
                                : 'Not answered (optional)',
                            'Count' => $missing,
                            'Percentage' => $question->required ? $missing / $eligibleCount : null,
                            'Average Rating' => null,
                        ]);
                    }
                    return $responseRows;
                }
            )
            ->values();
    }

    private function evaluationFeedbackReport(int $eventId, ?EventDay $eventDay, array $filters): array
    {
        $evaluations = Evaluation::query()
            ->with(['participant.registeredEventDay', 'answers.question'])
            ->whereHas('participant', fn ($query) => $query
                ->where('event_id', $eventId)
                ->when($eventDay, fn ($participantQuery) => $participantQuery
                    ->where('registered_event_day_id', $eventDay->id)))
            ->orderBy('id')
            ->get();

        $ratingCounts = ['Needs Improvement' => collect(), 'Poor' => collect()];
        $generalComments = collect();
        foreach ($evaluations as $evaluation) {
            $participant = $evaluation->participant;
            foreach ($evaluation->answers as $answer) {
                $question = $answer->question;
                if (!$question || (int) $question->event_id !== $eventId) continue;

                $questionText = mb_strtolower($question->question);
                $isGeneralComment = str_contains($questionText, 'comment')
                    && str_contains($questionText, 'suggest');
                $answerText = $this->reportAnswer($answer->answer);
                if ($isGeneralComment && trim($answerText) !== '') {
                    $generalComments->push([
                        'Section' => 'SECTION 2 — GENERAL COMMENTS / SUGGESTIONS',
                        'Participant ID' => $participant?->participant_code,
                        'Event Day' => $this->eventDayLabel($participant?->registeredEventDay),
                        'Evaluation Question' => $question->question,
                        'Rating' => '',
                        'Written Feedback' => $answerText,
                    ]);
                    continue;
                }

                $ratingRaw = trim($answerText);
                $rating = match (strtolower($ratingRaw)) {
                    '1' => 'Poor',
                    '2' => 'Needs Improvement',
                    'needs improvement' => 'Needs Improvement',
                    'poor' => 'Poor',
                    default => null,
                };
                if (!$rating) continue;
                if ($filters['evaluation_question_id'] && (int) $filters['evaluation_question_id'] !== (int) $question->id) continue;
                if ($filters['evaluation_rating'] && $filters['evaluation_rating'] !== $rating) continue;

                $questionKey = (int) $question->id;
                if (!$ratingCounts[$rating]->has($questionKey)) {
                    $ratingCounts[$rating]->put($questionKey, [
                        'Evaluation Question' => $question->question,
                        'Count' => 0,
                        'Written Feedback' => collect(),
                    ]);
                }

                $group = $ratingCounts[$rating]->get($questionKey);
                $group['Count']++;
                $explanation = trim((string) $answer->remarks);
                if ($explanation !== '') $group['Written Feedback']->push($explanation);
                $ratingCounts[$rating]->put($questionKey, $group);
            }
        }

        $grouped = [];
        foreach (['Needs Improvement', 'Poor'] as $rating) {
            $grouped[$rating] = $ratingCounts[$rating]
                ->sortBy(fn (array $group) => mb_strtolower($group['Evaluation Question']))
                ->map(function (array $group) {
                    $feedback = $group['Written Feedback']->values();
                    if ($feedback->isEmpty()) $feedback = collect(['']);
                    return $feedback->map(fn (string $text, int $index) => [
                        'Evaluation Question' => $index === 0 ? $group['Evaluation Question'] : '',
                        'Count' => $index === 0 ? $group['Count'] : '',
                        'Written Feedback' => $text,
                    ])->all();
                })
                ->flatten(1)
                ->values();
        }

        return [
            'Needs Improvement' => $grouped['Needs Improvement'],
            'Poor' => $grouped['Poor'],
            'General Comments' => $generalComments
                ->values()
                ->map(fn (array $row, int $index) => [
                    'No.' => $index + 1,
                    'Participant ID' => $row['Participant ID'],
                    'Event Day' => $row['Event Day'],
                    'Comments / Suggestions' => $row['Written Feedback'],
                ]),
        ];
    }

    private function evaluationFeedbackCounts(Collection $rows): array
    {
        $questionRows = $rows->filter(fn ($row) => ($row['Section'] ?? null) === 'SECTION 1 — QUESTION-SPECIFIC IMPROVEMENT FEEDBACK');
        return [
            'total' => $questionRows->count(),
            'needs_improvement' => $questionRows->where('Rating', 'Needs Improvement')->count(),
            'poor' => $questionRows->where('Rating', 'Poor')->count(),
            'general' => $rows->filter(fn ($row) => ($row['Section'] ?? null) === 'SECTION 2 — GENERAL COMMENTS / SUGGESTIONS')->count(),
        ];
    }

    private function downloadEvaluationFeedbackWorkbook(int $eventId, ?EventDay $eventDay, array $sections)
    {
        $spreadsheet = new Spreadsheet();
        $feedbackSheet = $spreadsheet->getActiveSheet();
        $feedbackSheet->setTitle('Evaluation Feedback');
        $this->styleFeedbackWorksheet($feedbackSheet, 'Evaluation Feedback', $eventId, $eventDay);

        $row = 4;
        foreach (['Needs Improvement', 'Poor'] as $rating) {
            $feedbackSheet->mergeCells("A{$row}:C{$row}");
            $feedbackSheet->setCellValue("A{$row}", $rating === 'Needs Improvement'
                ? 'SECTION 1 — NEEDS IMPROVEMENT FEEDBACK'
                : 'SECTION 2 — POOR FEEDBACK');
            $this->styleFeedbackSection($feedbackSheet, "A{$row}:C{$row}");
            $row++;

            foreach (['Evaluation Question', 'Count', 'Written Feedback'] as $column => $header) {
                $feedbackSheet->setCellValue(Coordinate::stringFromColumnIndex($column + 1) . $row, $header);
            }
            $this->styleFeedbackHeader($feedbackSheet, "A{$row}:C{$row}");
            $row++;

            $items = $sections[$rating];
            if ($items->isEmpty()) {
                $feedbackSheet->mergeCells("A{$row}:C{$row}");
                $feedbackSheet->setCellValue("A{$row}", 'No responses recorded.');
                $this->styleFeedbackData($feedbackSheet, "A{$row}:C{$row}", true);
                $row++;
                continue;
            }

            foreach ($items as $item) {
                $feedbackSheet->fromArray(array_values($item), null, "A{$row}");
                $this->styleFeedbackData($feedbackSheet, "A{$row}:C{$row}");
                $feedbackSheet->getRowDimension($row)->setRowHeight(-1);
                $row++;
            }
            $row++;
        }

        $commentsSheet = $spreadsheet->createSheet();
        $commentsSheet->setTitle('General Comments');
        $this->styleFeedbackWorksheet($commentsSheet, 'General Comments', $eventId, $eventDay);
        $commentsSheet->mergeCells('A4:D4');
        $commentsSheet->setCellValue('A4', 'SECTION 3 — GENERAL COMMENTS / SUGGESTIONS');
        $this->styleFeedbackSection($commentsSheet, 'A4:D4');
        $commentHeaders = ['No.', 'Participant ID', 'Event Day', 'Comments / Suggestions'];
        foreach ($commentHeaders as $index => $header) {
            $commentsSheet->setCellValue(Coordinate::stringFromColumnIndex($index + 1) . '5', $header);
        }
        $this->styleFeedbackHeader($commentsSheet, 'A5:D5');
        $row = 6;
        if ($sections['General Comments']->isEmpty()) {
            $commentsSheet->mergeCells('A6:D6');
            $commentsSheet->setCellValue('A6', 'No comments or suggestions recorded.');
            $this->styleFeedbackData($commentsSheet, 'A6:D6', true);
        } else {
            foreach ($sections['General Comments'] as $item) {
                $commentsSheet->fromArray(array_values($item), null, "A{$row}");
                $this->styleFeedbackData($commentsSheet, "A{$row}:D{$row}");
                $commentsSheet->getRowDimension($row)->setRowHeight(-1);
                $row++;
            }
        }

        $writer = new Xlsx($spreadsheet);
        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, 'evaluation-feedback.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    private function styleFeedbackWorksheet(Worksheet $sheet, string $title, int $eventId, ?EventDay $eventDay): void
    {
        $lastColumn = $title === 'General Comments' ? 'D' : 'C';
        $sheet->mergeCells("A1:{$lastColumn}1");
        $sheet->setCellValue('A1', '2026 CENTRAL LUZON RSTW — EVALUATION FEEDBACK REPORT');
        $sheet->getStyle("A1:{$lastColumn}1")->applyFromArray([
            'font' => ['bold' => true, 'size' => 16, 'color' => ['rgb' => 'FFFFFF'], 'name' => 'Carlito'],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '17365D']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'borders' => ['bottom' => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['rgb' => '17365D']]],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(34);
        $event = Event::find($eventId);
        $scope = $eventDay ? 'Day ' . $eventDay->day_number : 'All Days';
        $sheet->mergeCells("A2:{$lastColumn}2");
        $sheet->setCellValue('A2', 'Event: ' . ($event?->name ?? 'N/A') . ' | Report Scope: ' . $scope . ' | Generated: ' . now()->format('d M Y, g:i A'));
        $sheet->getStyle("A2:{$lastColumn}2")->applyFromArray([
            'font' => ['name' => 'Carlito', 'size' => 10, 'color' => ['rgb' => '595959']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
        ]);
        $sheet->getRowDimension(2)->setRowHeight(28);
        $sheet->getRowDimension(3)->setRowHeight(8);
        $sheet->getDefaultRowDimension()->setRowHeight(-1);
        $sheet->getStyle("A1:{$lastColumn}" . max(6, $sheet->getHighestRow()))->getFont()->setName('Carlito');
        $widths = $title === 'General Comments'
            ? ['A' => 8, 'B' => 20, 'C' => 16, 'D' => 86]
            : ['A' => 58, 'B' => 12, 'C' => 86];
        foreach ($widths as $column => $width) $sheet->getColumnDimension($column)->setWidth($width);
        $sheet->getPageSetup()->setOrientation(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE);
        $sheet->getPageSetup()->setFitToWidth(1)->setFitToHeight(0);
        $sheet->getPageSetup()->setPaperSize(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::PAPERSIZE_A4);
        $sheet->getPageMargins()->setTop(0.35)->setBottom(0.35)->setLeft(0.3)->setRight(0.3);
        $sheet->setShowGridlines(false);
        $sheet->freezePane('A6');
    }

    private function styleFeedbackSection(Worksheet $sheet, string $range): void
    {
        $sheet->getStyle($range)->applyFromArray([
            'font' => ['name' => 'Carlito', 'bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 11],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1F4E78']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
        ]);
        $sheet->getRowDimension((int) preg_replace('/\\D/', '', explode(':', $range)[0]))->setRowHeight(22);
    }

    private function styleFeedbackHeader(Worksheet $sheet, string $range): void
    {
        $sheet->getStyle($range)->applyFromArray([
            'font' => ['name' => 'Carlito', 'bold' => true, 'color' => ['rgb' => '17365D'], 'size' => 11],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'D9EAF7']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'A6BED3']]],
        ]);
        $row = (int) preg_replace('/\\D/', '', explode(':', $range)[0]);
        $sheet->getRowDimension($row)->setRowHeight(28);
    }

    private function styleFeedbackData(Worksheet $sheet, string $range, bool $center = false): void
    {
        $sheet->getStyle($range)->applyFromArray([
            'font' => ['name' => 'Carlito', 'size' => 11, 'color' => ['rgb' => '000000']],
            'alignment' => ['vertical' => Alignment::VERTICAL_TOP, 'wrapText' => true,
                'horizontal' => $center ? Alignment::HORIZONTAL_CENTER : Alignment::HORIZONTAL_LEFT],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'A6BED3']]],
        ]);
    }

    private function renderEvaluationFeedbackPdfHtml(int $eventId, ?EventDay $eventDay, array $sections): string
    {
        $event = Event::find($eventId);
        $scope = $eventDay ? 'Day ' . $eventDay->day_number : 'All Days';
        $html = '<html><head><style>body{font-family:Carlito,Calibri,Arial,sans-serif;font-size:11px;color:#000;margin:24px}h1{font-size:16px;text-align:center;color:#fff;background:#17365D;padding:10px 8px;margin:0}.meta{text-align:center;color:#595959;margin:0 0 12px;padding:8px 4px;font-size:10px}h2{font-size:12px;color:#fff;background:#1F4E78;padding:6px 8px;margin:16px 0 0}table{border-collapse:collapse;width:100%;table-layout:fixed;margin-bottom:10px}th{background:#D9EAF7;color:#17365D;text-align:center;padding:7px 6px;font-size:11px;border:1px solid #A6BED3}td{border:1px solid #A6BED3;padding:6px;font-size:11px;vertical-align:top;overflow-wrap:break-word}tr:nth-child(even){background:#F7FBFF}thead{display:table-header-group}tr{page-break-inside:avoid}.question{width:32%}.count{width:8%}.written{width:60%}.no{width:6%}.participant{width:18%}.day{width:12%}.comment{width:64%}</style></head><body>';
        $html .= '<h1>2026 CENTRAL LUZON RSTW — EVALUATION FEEDBACK REPORT</h1><div class="meta">Event: ' . e($event?->name ?? 'N/A') . ' | Report Scope: ' . e($scope) . ' | Generated: ' . e(now()->format('d M Y, g:i A')) . '</div>';
        foreach (['Needs Improvement', 'Poor'] as $rating) {
            $section = $rating === 'Needs Improvement' ? 'SECTION 1 — NEEDS IMPROVEMENT FEEDBACK' : 'SECTION 2 — POOR FEEDBACK';
            $html .= '<h2>' . e($section) . '</h2><table><colgroup><col class="question"><col class="count"><col class="written"></colgroup><thead><tr><th>Evaluation Question</th><th>Count</th><th>Written Feedback</th></tr></thead><tbody>';
            if ($sections[$rating]->isEmpty()) {
                $html .= '<tr><td colspan="3">No responses recorded.</td></tr>';
            } else {
                foreach ($sections[$rating] as $item) {
                    $html .= '<tr><td>' . e((string) $item['Evaluation Question']) . '</td><td>' . e((string) $item['Count']) . '</td><td>' . e((string) $item['Written Feedback']) . '</td></tr>';
                }
            }
            $html .= '</tbody></table>';
        }
        $html .= '<h2>SECTION 3 — GENERAL COMMENTS / SUGGESTIONS</h2><table><colgroup><col class="no"><col class="participant"><col class="day"><col class="comment"></colgroup><thead><tr><th>No.</th><th>Participant ID</th><th>Event Day</th><th>Comments / Suggestions</th></tr></thead><tbody>';
        if ($sections['General Comments']->isEmpty()) {
            $html .= '<tr><td colspan="4">No comments or suggestions recorded.</td></tr>';
        } else {
            foreach ($sections['General Comments'] as $item) {
                $html .= '<tr><td>' . e((string) $item['No.']) . '</td><td>' . e((string) $item['Participant ID']) . '</td><td>' . e((string) $item['Event Day']) . '</td><td>' . e((string) $item['Comments / Suggestions']) . '</td></tr>';
            }
        }
        return $html . '</tbody></table></body></html>';
    }


    /*
    |--------------------------------------------------------------------------
    | Evaluation Responses
    |--------------------------------------------------------------------------
    */

    private function evaluationResponsesReport(
        int $eventId,
        ?EventDay $eventDay
    ): Collection {

        $evaluations = Evaluation::query()
            ->with([
                'participant.registeredEventDay',
                'answers.question',
                'gameSession.prize',
            ])
            ->whereHas(
                'participant',
                fn ($query) =>
                    $query->where(
                        'event_id',
                        $eventId
                    )
                        ->when(
                            $eventDay,
                            fn ($participantQuery) =>
                                $participantQuery->where(
                                    'registered_event_day_id',
                                    $eventDay->id
                                )
                        )
            )
            ->orderByDesc('created_at')
            ->get();

        $questions = EvaluationQuestion::query()
            ->where('event_id', $eventId)
            ->where(function ($query) use ($evaluations) {
                $query->where('is_active', true);
                if ($evaluations->isNotEmpty()) {
                    $query->orWhereHas('answers', fn ($answerQuery) => $answerQuery->whereIn(
                        'evaluation_id',
                        $evaluations->pluck('id')
                    ));
                }
            })
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return $evaluations->flatMap(function (Evaluation $evaluation) use ($questions) {
            $participant = $evaluation->participant;
            $prize = $evaluation->gameSession?->prize;
            $answers = $evaluation->answers->keyBy('evaluation_question_id');

            return $questions
                ->map(function (EvaluationQuestion $question) use ($answers, $participant, $evaluation, $prize) {
                    $answer = $answers->get($question->id);
                    $value = $answer ? $this->reportAnswer($answer->answer) : '';
                    $missingLabel = !$question->created_at || !$evaluation->created_at
                        || $question->created_at->lte($evaluation->created_at)
                            ? ($question->required ? 'No response recorded' : 'Not answered (optional)')
                            : 'Question added after submission';

                    return [
                        'Participant Code' => $participant?->participant_code,
                        'Participant Name' => $participant?->name,
                        'Event Day' => $this->eventDayLabel($participant?->registeredEventDay),
                        'Submitted At' => $evaluation->created_at,
                        'Section' => $this->evaluationSectionLabel($question),
                        'Question' => $question->question,
                        'Type' => $this->questionTypeLabel($question->type),
                        'Answer' => $value !== '' ? $value : $missingLabel,
                        'Other Response' => $answer?->other_text,
                        'Remarks' => $answer?->remarks,
                        'Wheel Spun' => $evaluation->gameSession?->wheel_spun ? 'Yes' : 'No',
                        'Prize' => $prize?->type === 'thank_you' ? 'No Prize' : $prize?->name,
                    ];
                });
        })->values();
    }

    private function evaluationSectionLabel(EvaluationQuestion $question): string
    {
        $text = mb_strtolower($question->question);
        if (str_contains($text, 'date of visit') || str_contains($text, 'event/program attended') || str_contains($text, 'attended/visited')) {
            return 'Section 1 — Visit / Event Information';
        }
        if (str_contains($text, 'how did you') || str_contains($text, 'hear about') || str_contains($text, 'know about')) {
            return 'Section 2 — Event Discovery';
        }
        if ($question->type === 'text' || str_contains($text, 'comment') || str_contains($text, 'suggestion')) {
            return 'Section 5 — Comments / Suggestions';
        }
        if (str_contains($text, 'overall experience') || str_contains($text, 'attend this event again') || str_contains($text, 'attend again')) {
            return 'Section 4 — Overall Experience';
        }
        return 'Section 3 — Event Evaluation / Ratings';
    }

    private function evaluationSectionOrder(EvaluationQuestion $question): int
    {
        return match (true) {
            str_starts_with($this->evaluationSectionLabel($question), 'Section 1') => 1,
            str_starts_with($this->evaluationSectionLabel($question), 'Section 2') => 2,
            str_starts_with($this->evaluationSectionLabel($question), 'Section 3') => 3,
            str_starts_with($this->evaluationSectionLabel($question), 'Section 4') => 4,
            default => 5,
        };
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
                            ->whereNull('completion_source')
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

    /** Build the approved summary workbook with values computed from live responses. */
    private function buildEvaluationSummaryWorkbook(int $eventId, ?EventDay $eventDay): Spreadsheet
    {
        $templatePath = base_path('resources/templates/RSTW_Bingo_Card_Evaluation_Summary_Report_Affiliation_Linked.xlsx');
        abort_unless(is_file($templatePath), 500, 'Evaluation summary workbook template is missing.');

        $spreadsheet = IOFactory::load($templatePath);
        $summarySheet = $spreadsheet->getSheetByName('Evaluation Summary');
        $rawSheet = $spreadsheet->getSheetByName('Raw Responses');
        abort_unless($summarySheet && $rawSheet, 500, 'Evaluation summary workbook is missing a required sheet.');
        if (Coordinate::columnIndexFromString($rawSheet->getHighestColumn()) > 19) {
            $rawSheet->removeColumn('T', Coordinate::columnIndexFromString($rawSheet->getHighestColumn()) - 19);
        }

        $evaluations = Evaluation::query()
            ->with(['participant', 'answers'])
            ->whereHas('participant', fn ($query) => $query
                ->where('event_id', $eventId)
                ->when($eventDay, fn ($participantQuery) => $participantQuery
                    ->where('registered_event_day_id', $eventDay->id)))
            ->orderBy('id')
            ->get();

        $questions = EvaluationQuestion::query()
            ->where('event_id', $eventId)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $normalize = fn (?string $value): string => trim((string) preg_replace(
            '/[^a-z0-9]+/i',
            ' ',
            mb_strtolower((string) $value)
        ));
        $findQuestion = fn (callable $predicate) => $questions->first($predicate);
        $dateQuestion = $findQuestion(fn (EvaluationQuestion $question) => $normalize($question->question) === 'date of visit');
        $programQuestion = $findQuestion(fn (EvaluationQuestion $question) => str_contains($normalize($question->question), 'event program attended visited'));
        $sourceQuestion = $findQuestion(fn (EvaluationQuestion $question) => str_contains($normalize($question->question), 'how did you know hear'));
        $futureQuestion = $findQuestion(fn (EvaluationQuestion $question) => str_contains($normalize($question->question), 'attend this event again'));

        $ratingChoices = ['outstanding', 'very satisfactory', 'satisfactory', 'needs improvement', 'poor'];
        $ratingQuestions = $questions
            ->filter(function (EvaluationQuestion $question) use ($ratingChoices, $normalize) {
                $options = collect($question->options ?? [])->map(fn ($option) => $normalize((string) $option));
                return $options->count() === 5 && $options->sort()->values()->all() === collect($ratingChoices)->sort()->values()->all();
            })
            ->values()
            ->take(9);

        $rowCapacity = 2000;
        if ($evaluations->count() > $rowCapacity) {
            $rawSheet->insertNewRowBefore(2003, $evaluations->count() - $rowCapacity);
        }

        $answerText = function (Evaluation $evaluation, ?EvaluationQuestion $question, string $separator = '; '): string {
            if (!$question) {
                return '';
            }
            $answer = $evaluation->answers->firstWhere('evaluation_question_id', $question->id);
            return $answer
                ? $this->reportAnswerValues($answer->answer)->filter()->implode($separator)
                : '';
        };

        foreach ($evaluations as $index => $evaluation) {
            $participant = $evaluation->participant;
            $row = $index + 2;
            $values = [
                'A' => $participant?->participant_code,
                'B' => $evaluation->created_at?->format('Y-m-d H:i:s'),
                'C' => $evaluation->privacy_consent_at ? 'Yes' : 'No',
                'D' => $participant?->name,
                'E' => $participant?->sector,
                'F' => $participant?->contact_number,
                'G' => $answerText($evaluation, $dateQuestion),
                'H' => $answerText($evaluation, $programQuestion),
                'I' => $answerText($evaluation, $sourceQuestion),
                'S' => $answerText($evaluation, $futureQuestion),
            ];

            foreach ($ratingQuestions as $ratingIndex => $question) {
                $column = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(10 + $ratingIndex);
                $rawSheet->setCellValue($column . '1', 'Q' . ($ratingIndex + 1) . ' - ' . $question->question);
                $values[$column] = $answerText($evaluation, $question);
            }
            $values['S'] = $answerText($evaluation, $futureQuestion);

            foreach ($values as $column => $value) {
                $rawSheet->setCellValue($column . $row, $value);
            }
        }


        $scope = $eventDay ? 'Day ' . $eventDay->day_number : 'All Days';
        $summarySheet->setCellValue(
            'A2',
            (string) $summarySheet->getCell('A2')->getValue()
                . ' | Report Scope: ' . $scope
                . ' | Generated: ' . now()->format('d M Y, g:i A')
        );

        // Keep the workbook's established layout while storing calculated values
        // directly, so Excel and PDF use the same current database snapshot.
        $totalRespondents = $evaluations->count();
        $getAnswer = fn (Evaluation $evaluation, ?EvaluationQuestion $question) => $question
            ? $evaluation->answers->firstWhere('evaluation_question_id', $question->id)?->answer
            : null;
        $answerOptions = fn (Evaluation $evaluation, ?EvaluationQuestion $question) => $this->reportAnswerValues(
            $getAnswer($evaluation, $question)
        )->map(fn ($answer) => trim((string) $answer))->filter()->unique()->values();
        $countOption = function (?EvaluationQuestion $question, string $option) use ($evaluations, $answerOptions): int {
            return $evaluations->filter(fn (Evaluation $evaluation) => $answerOptions($evaluation, $question)->contains($option))->count();
        };
        $writeCountPercent = function (string $countCell, string $percentCell, int $count, int $denominator) use ($summarySheet): void {
            $summarySheet->setCellValue($countCell, $count);
            $summarySheet->setCellValue($percentCell, $denominator > 0 ? $count / $denominator : 0);
        };

        $summarySheet->setCellValue('A5', $totalRespondents);
        $summarySheet->setCellValue('C4', 'OVERALL EXPERIENCE WEIGHTED MEAN');
        $summarySheet->setCellValue('E4', 'WILL ATTEND AGAIN');
        $summarySheet->getStyle('C4:D4')->getAlignment()->setWrapText(true)->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER);
        $summarySheet->getRowDimension(4)->setRowHeight(28);
        $summarySheet->setCellValue('E49', 'Weighted Mean');
        $summarySheet->setCellValue('F49', 'Verbal Interpretation');
        $summarySheet->setCellValue('A49', 'Evaluation Question');

        $affiliations = ['Government', 'Private Sector', 'Academia', 'Non-Profit / NGO', 'Individual', 'Other'];
        foreach ($affiliations as $offset => $affiliation) {
            $row = 10 + $offset;
            $count = $evaluations->filter(fn (Evaluation $evaluation) => trim((string) $evaluation->participant?->sector) === $affiliation)->count();
            $writeCountPercent("C{$row}", "D{$row}", $count, $totalRespondents);
        }

        foreach ([18 => 'Day 1 (October 26, 2026)', 19 => 'Day 2 (October 27, 2026)', 20 => 'Day 3 (October 28, 2026)'] as $row => $dateLabel) {
            $writeCountPercent("C{$row}", "D{$row}", $countOption($dateQuestion, $dateLabel), $totalRespondents);
        }

        for ($row = 23; $row <= 37; $row++) {
            $option = trim((string) $summarySheet->getCell("B{$row}")->getValue());
            $writeCountPercent("C{$row}", "D{$row}", $countOption($programQuestion, $option), $totalRespondents);
            $summarySheet->getRowDimension($row)->setRowHeight(max(20, min(60, 15 * (int) ceil(mb_strlen($option) / 54))));
            $summarySheet->getStyle("B{$row}")->getAlignment()->setWrapText(true)->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER);
        }
        for ($row = 41; $row <= 46; $row++) {
            $option = trim((string) $summarySheet->getCell("A{$row}")->getValue());
            $writeCountPercent("B{$row}", "C{$row}", $countOption($sourceQuestion, $option), $totalRespondents);
        }

        $multiNote = 'Multiple responses allowed; combined percentages may exceed 100%.';
        $summarySheet->mergeCells('A38:D38');
        $summarySheet->setCellValue('A38', $multiNote);
        $summarySheet->mergeCells('A47:D47');
        $summarySheet->setCellValue('A47', $multiNote);
        foreach (['A38:D38', 'A47:D47'] as $range) {
            $summarySheet->getStyle($range)->applyFromArray([
                'font' => ['name' => 'Carlito', 'size' => 9, 'italic' => true, 'color' => ['rgb' => '666666']],
                'alignment' => ['vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER, 'wrapText' => true],
            ]);
        }
        $summarySheet->getRowDimension(38)->setRowHeight(24);
        $summarySheet->getRowDimension(47)->setRowHeight(24);

        $ratingRows = [50, 56, 62, 68, 74, 80, 86, 92, 98];
        $choices = ['Outstanding', 'Very Satisfactory', 'Satisfactory', 'Needs Improvement', 'Poor'];
        $ratingValues = [];
        for ($questionIndex = 0; $questionIndex < count($ratingRows); $questionIndex++) {
            $question = $ratingQuestions[$questionIndex] ?? null;
            $baseRow = $ratingRows[$questionIndex];
            if ($question) {
                $summarySheet->setCellValue('A' . $baseRow, ($questionIndex + 1) . '. ' . $question->question);
            }
            $counts = [];
            foreach ($choices as $choiceIndex => $choice) {
                $count = $question ? $countOption($question, $choice) : 0;
                $counts[] = $count;
                $row = $baseRow + $choiceIndex;
                $summarySheet->setCellValue("C{$row}", $count);
                $denominator = array_sum(array_map(fn ($rating) => $question ? $countOption($question, $rating) : 0, $choices));
                $summarySheet->setCellValue("D{$row}", $denominator > 0 ? $count / $denominator : 0);
            }
            $validCount = array_sum($counts);
            $weightedMean = $validCount > 0
                ? array_sum(array_map(fn (int $count, int $index) => $count * (5 - $index), $counts, array_keys($counts))) / $validCount
                : null;
            $summarySheet->setCellValue("E{$baseRow}", $weightedMean === null ? 'N/A' : $weightedMean);
            $summarySheet->setCellValue("F{$baseRow}", $this->evaluationVerbalInterpretation($weightedMean));
            $questionLabel = (string) $summarySheet->getCell("A{$baseRow}")->getValue();
            $summarySheet->getStyle("A{$baseRow}")->getAlignment()->setWrapText(true)->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_TOP);
            $summarySheet->getRowDimension($baseRow)->setRowHeight(max(28, min(60, 15 * (int) ceil(mb_strlen($questionLabel) / 38))));
            $ratingValues[] = [$validCount, $weightedMean];
        }

        $overallRating = $ratingValues[8] ?? [0, null];
        $summarySheet->setCellValue('C5', $overallRating[1] === null
            ? "N/A\nNo Responses"
            : number_format($overallRating[1], 2) . "\n" . $this->evaluationVerbalInterpretation($overallRating[1]));
        $summarySheet->getStyle('C5')->getAlignment()->setWrapText(true)->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER);
        $summarySheet->getRowDimension(5)->setRowHeight(24);
        $summarySheet->getRowDimension(6)->setRowHeight(24);
        $futureYes = $countOption($futureQuestion, 'Yes');
        $futureResponses = $evaluations->filter(fn (Evaluation $evaluation) => $answerOptions($evaluation, $futureQuestion)->isNotEmpty())->count();
        $summarySheet->setCellValue('E5', $futureResponses > 0 ? $futureYes / $futureResponses : 0);
        $summarySheet->setCellValue('B107', $futureYes);
        $summarySheet->setCellValue('C107', $futureResponses > 0 ? $futureYes / $futureResponses : 0);
        $futureNo = $countOption($futureQuestion, 'No');
        $summarySheet->setCellValue('B108', $futureNo);
        $summarySheet->setCellValue('C108', $futureResponses > 0 ? $futureNo / $futureResponses : 0);

        $summaryHighestRow = $summarySheet->getHighestRow();
        if ($summaryHighestRow > 108) {
            $summarySheet->removeRow(109, $summaryHighestRow - 108);
        }

        $summarySheet->setCellValue('A104', 'SECTION 3 — FUTURE ATTENDANCE');
        $summarySheet->getStyle('A22:F108')->getAlignment()->setWrapText(true)->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_TOP);
        $summarySheet->getPageSetup()->setOrientation(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE)
            ->setPaperSize(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::PAPERSIZE_A3)
            ->setFitToPage(true)->setFitToWidth(1)->setFitToHeight(0)
            ->setPrintArea('A1:F108');
        $summarySheet->setShowGridlines(false);
        $spreadsheet->setActiveSheetIndexByName('Evaluation Summary');

        return $spreadsheet;
    }

    private function evaluationVerbalInterpretation(?float $weightedMean): string
    {
        if ($weightedMean === null) {
            return 'No Responses';
        }

        return match (true) {
            $weightedMean >= 4.5 => 'Outstanding',
            $weightedMean >= 3.5 => 'Very Satisfactory',
            $weightedMean >= 2.5 => 'Satisfactory',
            $weightedMean >= 1.5 => 'Needs Improvement',
            default => 'Poor',
        };
    }

    /** Export the populated approved workbook as Excel. */
    private function downloadEvaluationSummaryWorkbook(int $eventId, ?EventDay $eventDay, array $filters)
    {
        $spreadsheet = $this->buildEvaluationSummaryWorkbook($eventId, $eventDay);

        $writer = new Xlsx($spreadsheet);
        $writer->setPreCalculateFormulas(false);

        return response()->streamDownload(
            fn () => $writer->save('php://output'),
            'RSTW_Bingo_Card_Evaluation_Summary_Report_Affiliation_Linked.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
        );
    }

    /** Render the same approved workbook sheet for PDF output. */
    private function downloadEvaluationSummaryPdf(int $eventId, ?EventDay $eventDay, array $filters)
    {
        $spreadsheet = $this->buildEvaluationSummaryWorkbook($eventId, $eventDay);
        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Pdf\Dompdf($spreadsheet);
        $writer->setSheetIndex(0);
        $writer->setOrientation(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE);
        $writer->setPaperSize(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::PAPERSIZE_A3);

        return response()->streamDownload(
            fn () => $writer->save('php://output'),
            'RSTW_Bingo_Card_Evaluation_Summary_Report_Affiliation_Linked.pdf',
            ['Content-Type' => 'application/pdf']
        );
    }

    private function downloadExcel(
        string $report,
        string $heading,
        ?Event $event,
        ?EventDay $eventDay,
        Collection $rows,
        array $filters = []
    ) {
        $spreadsheet =
            new Spreadsheet();


        $sheet =
            $spreadsheet
                ->getActiveSheet();


        /*
         * Worksheet name.
         */
        $reportLabels = [
            'activity-log' => 'Activity Log',
            'participants' => 'Participants',
            'booths' => 'Booth Visits',
            'booth-summary' => 'Booth Summary',
            'prize-release' => 'Prize Release',
            'evaluation-feedback' => 'Evaluation Feedback',
            'daily-summary' => 'Daily Summary',
            'evaluation-responses' => 'Evaluation Responses',
        ];
        $reportLabel = $reportLabels[$report] ?? ucwords(str_replace('-', ' ', $report));
        $sheetName = substr($reportLabel, 0, 31);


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

        if ($report === 'evaluation-feedback') {
            $headers = array_values(array_filter($headers, fn ($header) => $header !== 'Section'));
        }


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
            '2026 CENTRAL LUZON RSTW — '
                . strtoupper($reportLabel)
                . ' REPORT'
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
                            'FFFFFF',
                    ],
                    'name' => 'Carlito',
                ],

                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => '17365D'],
                ],
                'alignment' => [
                    'horizontal' =>
                        Alignment::HORIZONTAL_CENTER,

                    'vertical' =>
                        Alignment::VERTICAL_CENTER,
                ],

                'borders' => [
                    'bottom' => [
                        'borderStyle' => Border::BORDER_MEDIUM,
                        'color' => ['rgb' => '17365D'],
                    ],
                ],
            ]);


        $sheet
            ->getRowDimension(
                1
            )
            ->setRowHeight(
                34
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

        $filterLabels = [];
        if (!empty($filters['booth_id'])) {
            $boothName = Booth::withTrashed()
                ->where('event_id', $event?->id)
                ->whereKey($filters['booth_id'])
                ->value('booth_name');
            if ($boothName) $filterLabels[] = 'Booth: ' . $boothName;
        }
        if (!empty($filters['zone'])) $filterLabels[] = 'Zone: ' . $filters['zone'];
        if (!empty($filters['category'])) $filterLabels[] = 'Category: ' . $filters['category'];
        if (!empty($filters['completion_status'])) {
            $filterLabels[] = 'Status: ' . ($filters['completion_status'] === 'completed' ? 'Completed' : 'In Progress');
        }
        if (!empty($filters['prize_status'])) {
            $filterLabels[] = 'Prize Status: ' . ($filters['prize_status'] === PrizeRelease::STATUS_RELEASED ? 'Released' : 'Not Released');
        }
        if (!empty($filters['evaluation_question_id'])) {
            $questionLabel = EvaluationQuestion::where('event_id', $event?->id)->whereKey($filters['evaluation_question_id'])->value('question');
            if ($questionLabel) $filterLabels[] = 'Evaluation Question: ' . $questionLabel;
        }
        if (!empty($filters['evaluation_rating'])) $filterLabels[] = 'Rating: ' . $filters['evaluation_rating'];

        $meta = 'Event: ' . ($event?->name ?? 'N/A')
            . ' | Report Scope: ' . $dayLabel
            . ' | Generated: ' . now()->format('d M Y, g:i A');
        if ($filterLabels) {
            $meta .= ' | ' . implode(' | ', $filterLabels);
        }
        if ($report === 'evaluation-feedback') {
            $counts = $this->evaluationFeedbackCounts($rows);
            $meta .= ' | Total Question-Specific Feedback: ' . $counts['total']
                . ' | Needs Improvement Responses with Comments: ' . $counts['needs_improvement']
                . ' | Poor Responses with Comments: ' . $counts['poor']
                . ' | General Comments / Suggestions: ' . $counts['general'];
        }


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
                    'name' => 'Carlito',
                    'size' =>
                        10,

                    'color' => [
                        'rgb' =>
                            '595959',
                    ],
                ],

                'alignment' => [
                    'horizontal' => Alignment::HORIZONTAL_CENTER,
                    'vertical' =>
                        Alignment::VERTICAL_CENTER,
                    'wrapText' => true,
                ],
            ]);
        $sheet->getRowDimension(2)->setRowHeight(28);
        if ($report === 'evaluation-feedback') {
            $sheet->getRowDimension(2)->setRowHeight(48);
        }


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
                    'name' => 'Carlito',
                    'bold' =>
                        true,

                    'color' => [
                        'rgb' =>
                            '17365D',
                    ],

                    'size' =>
                        11,
                ],

                'fill' => [
                    'fillType' =>
                        Fill::FILL_SOLID,

                    'startColor' => [
                        'rgb' =>
                            'D9EAF7',
                    ],
                ],

                'alignment' => [
                    'horizontal' => Alignment::HORIZONTAL_CENTER,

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
                            'rgb' => 'A6BED3',
                        ],
                    ],
                ],
            ]);


        $sheet
            ->getRowDimension(
                $headerRow
            )
            ->setRowHeight(
                28
            );


        /*
        |--------------------------------------------------------------------------
        | Data Rows
        |--------------------------------------------------------------------------
        */

        $currentRow =
            5;


        if ($rows->isNotEmpty()) {

            $previousSection = null;
            foreach (
                $rows as $rowIndex => $row
            ) {

                if ($report === 'evaluation-feedback' && str_starts_with((string) ($row['Section'] ?? ''), 'No records found')) {
                    $sheet->mergeCells("A{$currentRow}:{$lastColumn}{$currentRow}");
                    $sheet->setCellValue("A{$currentRow}", $row['Section']);
                    $sheet->getStyle("A{$currentRow}:{$lastColumn}{$currentRow}")->getAlignment()
                        ->setHorizontal(Alignment::HORIZONTAL_CENTER)
                        ->setVertical(Alignment::VERTICAL_CENTER);
                    $currentRow++;
                    continue;
                }

                if ($report === 'evaluation-feedback' && !empty($row['Section'])
                    && $row['Section'] !== $previousSection
                    && !str_starts_with((string) ($row['Participant ID'] ?? ''), 'No records found')) {
                    $sheet->mergeCells("A{$currentRow}:{$lastColumn}{$currentRow}");
                    $sheet->setCellValue("A{$currentRow}", $row['Section']);
                    $sheet->getStyle("A{$currentRow}:{$lastColumn}{$currentRow}")->applyFromArray([
                        'font' => ['name' => 'Carlito', 'bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 11],
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1F4E78']],
                        'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
                    ]);
                    $sheet->getRowDimension($currentRow)->setRowHeight(22);
                    $currentRow++;
                    $previousSection = $row['Section'];
                }

                $columnIndex =
                    1;


                foreach (
                    $row as $key => $value
                ) {

                    if ($report === 'evaluation-feedback' && $key === 'Section') continue;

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
                            'F8FBFD'
                        );
                }

                if ($report === 'evaluation-summary' && $rowIndex > 0) {
                    $section = $row['Section'] ?? null;
                    $previousSection = $rows->get($rowIndex - 1)['Section'] ?? null;
                    if ($section && $section !== $previousSection) {
                        $sheet->getStyle("A{$currentRow}:{$lastColumn}{$currentRow}")->applyFromArray([
                            'font' => ['bold' => true, 'color' => ['rgb' => '671113']],
                            'borders' => ['top' => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['rgb' => '9C2424']]],
                        ]);
                    }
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
                'A6BED3'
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

        $sheet->getStyle("A5:{$lastColumn}{$lastDataRow}")->applyFromArray([
            'font' => ['name' => 'Carlito', 'size' => 11, 'color' => ['rgb' => '000000']],
        ]);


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


        $printLastRow = $lastDataRow;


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
            $header = (string) $headers[$i - 1];
            $width = min(54, max(14, mb_strlen($header) + 4));
            if (in_array($header, ['Before', 'After', 'Question', 'Answer / Response', 'Answer', 'Evaluation Question', 'Written Feedback'], true)) {
                $width = 48;
            } elseif (str_contains($header, 'Timestamp') || $header === 'Registered') {
                $width = 23;
            } elseif (in_array($header, ['Participant Code', 'Event Day', 'Status', 'Completion Status', 'Zone', 'Category'], true)) {
                $width = 19;
            }

            $sheet->getColumnDimension($column)->setAutoSize(false)->setWidth($width);

            if (in_array($header, ['Percentage', 'Completion %'], true)) {
                for ($row = 5; $row <= $lastDataRow; $row++) {
                    $cell = $sheet->getCell("{$column}{$row}");
                    $value = $cell->getValue();
                    if (is_string($value) && preg_match('/^\s*(-?\d+(?:\.\d+)?)%\s*$/', $value, $match)) {
                        $cell->setValue((float) $match[1] / 100);
                    }
                }
                $sheet->getStyle("{$column}5:{$column}{$lastDataRow}")->getNumberFormat()->setFormatCode('0.0%');
                $sheet->getColumnDimension($column)->setWidth(17);
            } elseif ($header === 'Average Rating') {
                $sheet->getStyle("{$column}5:{$column}{$lastDataRow}")->getNumberFormat()->setFormatCode('0.00');
            }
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
            ->setFitToPage(
                true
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


        $sheet
            ->getPageSetup()
            ->setPrintArea(
                "A1:{$lastColumn}{$printLastRow}"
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


    private function eventDayLabel(
        ?EventDay $eventDay
    ): string {

        return $eventDay
            ? 'Day '
                . $eventDay->day_number
            : '';
    }


    private function questionTypeLabel(
        string $type
    ): string {

        return ucwords(
            str_replace(
                '_',
                ' ',
                $type
            )
        );
    }


    /**
     * Convert numeric rating answers and the project's text-based
     * five-level evaluation scale to a common score from 1 to 5.
     * Ordinary choice questions are intentionally left unscored.
     */
    private function evaluationRatingScore(
        EvaluationQuestion $question,
        mixed $answer
    ): ?float {
        if (
            $question->type === 'rating'
            && is_numeric($answer)
        ) {
            $score = (float) $answer;

            return $score >= 1 && $score <= 5
                ? $score
                : null;
        }

        if ($question->type !== 'choice') {
            return null;
        }

        $scale = [
            'outstanding' => 5.0,
            'very satisfactory' => 4.0,
            'satisfactory' => 3.0,
            'needs improvement' => 2.0,
            'poor' => 1.0,
        ];

        $normalizedOptions = collect(
            $question->options ?? []
        )
            ->map(
                fn ($option) =>
                    strtolower(trim((string) $option))
            )
            ->filter()
            ->values();

        $isEvaluationScale =
            $normalizedOptions->count() >= 3
            && $normalizedOptions->every(
                fn ($option) =>
                    array_key_exists($option, $scale)
            );

        if (!$isEvaluationScale) {
            return null;
        }

        $normalizedAnswer = strtolower(
            trim((string) $answer)
        );

        return $scale[$normalizedAnswer] ?? null;
    }


    private function reportAnswerValues(
        mixed $value
    ): Collection {

        if (is_array($value)) {
            return collect(
                $value
            )
                ->map(
                    fn ($answer) =>
                        trim(
                            (string) $answer
                        )
                );
        }


        if (is_string($value)) {

            $decoded =
                json_decode(
                    $value,
                    true
                );


            if (
                json_last_error()
                === JSON_ERROR_NONE
                &&
                is_array($decoded)
            ) {
                return collect(
                    $decoded
                )
                    ->map(
                        fn ($answer) =>
                            trim(
                                (string) $answer
                            )
                    );
            }
        }


        return collect([
            trim(
                (string) ($value ?? '')
            ),
        ]);
    }


    private function reportAnswer(
        mixed $value
    ): string {

        return $this
            ->reportAnswerValues(
                $value
            )
            ->filter(
                fn ($answer) =>
                    $answer !== ''
            )
            ->implode(', ');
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
        Collection $rows,
        string $report = '',
        array $filters = []
    ): string {

        $reportLabels = [
            'activity-log' => 'Activity Log',
            'participants' => 'Participants',
            'booths' => 'Booth Visits',
            'booth-summary' => 'Booth Summary',
            'prize-release' => 'Prize Release',
            'daily-summary' => 'Daily Summary',
            'evaluation-summary' => 'Evaluation Summary',
            'evaluation-feedback' => 'Evaluation Feedback',
        ];
        $reportLabel = $reportLabels[$report] ?? trim(str_ireplace(' REPORT', '', $heading));
        $title = '2026 CENTRAL LUZON RSTW — ' . strtoupper($reportLabel) . ' REPORT';
        $dayLabel = $eventDay ? 'Day ' . $eventDay->day_number : 'All Days';
        $metaParts = [
            'Event: ' . ($event?->name ?? 'N/A'),
            'Report Scope: ' . $dayLabel,
            'Generated: ' . now()->format('d M Y, g:i A'),
        ];
        if (!empty($filters['booth_id'])) {
            $boothName = Booth::withTrashed()
                ->where('event_id', $event?->id)
                ->whereKey($filters['booth_id'])
                ->value('booth_name');
            if ($boothName) $metaParts[] = 'Booth: ' . $boothName;
        }
        if (!empty($filters['zone'])) $metaParts[] = 'Zone: ' . $filters['zone'];
        if (!empty($filters['category'])) $metaParts[] = 'Category: ' . $filters['category'];
        if (!empty($filters['completion_status'])) {
            $metaParts[] = 'Status: ' . ($filters['completion_status'] === 'completed' ? 'Completed' : 'In Progress');
        }
        if (!empty($filters['prize_status'])) {
            $metaParts[] = 'Prize Status: ' . ($filters['prize_status'] === PrizeRelease::STATUS_RELEASED ? 'Released' : 'Not Released');
        }
        if (!empty($filters['evaluation_question_id'])) {
            $questionLabel = EvaluationQuestion::where('event_id', $event?->id)->whereKey($filters['evaluation_question_id'])->value('question');
            if ($questionLabel) $metaParts[] = 'Evaluation Question: ' . $questionLabel;
        }
        if (!empty($filters['evaluation_rating'])) $metaParts[] = 'Rating: ' . $filters['evaluation_rating'];
        if ($report === 'evaluation-feedback') {
            $counts = $this->evaluationFeedbackCounts($rows);
            $metaParts[] = 'Total Question-Specific Feedback: ' . $counts['total'];
            $metaParts[] = 'Needs Improvement Responses with Comments: ' . $counts['needs_improvement'];
            $metaParts[] = 'Poor Responses with Comments: ' . $counts['poor'];
            $metaParts[] = 'General Comments / Suggestions: ' . $counts['general'];
        }

        $html =
            '<html>'
            . '<head>'
            . '<style>'

            . 'body{'
            . 'font-family:Carlito,Calibri,Arial,sans-serif;'
            . 'font-size:11px;'
            . 'color:#000000;'
            . 'margin:24px;'
            . '}'

            . 'h1{'
            . 'font-size:16px;'
            . 'font-weight:bold;'
            . 'font-family:Carlito,Calibri,Arial,sans-serif;'
            . 'text-align:center;'
            . 'color:#FFFFFF;'
            . 'background:#17365D;'
            . 'padding:10px 8px;'
            . 'margin:0;'
            . '}'

            . '.meta{'
            . 'color:#595959;'
            . 'text-align:center;'
            . 'margin:0 0 12px;'
            . 'padding:8px 4px;'
            . 'font-size:10px;'
            . 'line-height:1.35;'
            . '}'

            . 'table{'
            . 'border-collapse:collapse;'
            . 'width:100%;'
            . 'table-layout:fixed;'
            . '}'

            . 'th{'
            . 'background:#D9EAF7;'
            . 'color:#17365D;'
            . 'text-align:left;'
            . 'padding:7px 6px;'
            . 'font-size:11px;'
            . 'font-weight:bold;'
            . 'border:1px solid #A6BED3;'
            . 'overflow-wrap:break-word;'
            . 'word-wrap:break-word;'
            . '}'

            . 'td{'
            . 'border:1px solid #A6BED3;'
            . 'padding:6px;'
            . 'font-size:11px;'
            . 'vertical-align:top;'
            . 'overflow-wrap:break-word;'
            . 'word-wrap:break-word;'
            . '}'

            . 'tbody tr:nth-child(even){'
            . 'background:#F7FBFF;'
            . '}'

            . '.section-divider td{background:#1F4E78;color:#FFFFFF;font-weight:bold;border-color:#1F4E78;}'
            . 'thead{display:table-header-group;}tr{page-break-inside:avoid;}'

            . '</style>'
            . '</head>'

            . '<body>'

            . '<h1>'
            . e(
                $title
            )
            . '</h1>'

            . '<div class="meta">'

            . e(implode(' | ', $metaParts))

            . '</div>'

            . '<table>';


        if ($rows->isNotEmpty()) {

            $headers = array_keys($rows->first());
            if ($report === 'evaluation-feedback') {
                $headers = array_values(array_filter($headers, fn ($header) => $header !== 'Section'));
            }


            $columnWeights =
                collect(
                    $headers
                )
                    ->map(
                        fn ($header) =>
                            $this->pdfColumnWeight(
                                $header
                            )
                    );


            $totalColumnWeight =
                (float)
                $columnWeights->sum();


            $html .=
                '<colgroup>';


            foreach (
                $columnWeights as $weight
            ) {
                $html .=
                    '<col style="width:'
                    . round(
                        $weight
                        / $totalColumnWeight
                        * 100,
                        2
                    )
                    . '%">';
            }


            $html .=
                '</colgroup>';


            $html .=
                '<thead><tr>';


            foreach (
                $headers as $header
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


            $previousSection = null;
            foreach (
                $rows as $row
            ) {
                if ($report === 'evaluation-feedback' && str_starts_with((string) ($row['Section'] ?? ''), 'No records found')) {
                    $html .= '<tr><td colspan="' . count($headers) . '">' . e((string) $row['Section']) . '</td></tr>';
                    continue;
                }
                if (isset($row['Section']) && $row['Section'] !== $previousSection) {
                    $html .= '<tr class="section-divider"><td colspan="' . count($headers) . '">' . e((string) $row['Section']) . '</td></tr>';
                    $previousSection = $row['Section'];
                }

                $html .=
                    '<tr>';


                foreach (
                    $row as $header => $value
                ) {
                    if ($report === 'evaluation-feedback' && $header === 'Section') continue;

                    $html .=
                        '<td>'
                        . e(
                            $this->pdfValue(
                                $header,
                                $value
                            )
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


    private function pdfColumnWeight(
        string $header
    ): float {

        return match ($header) {
            'Question' =>
                2.8,

            'Evaluation Question' => 2.8,

            'Written Feedback',
            'Written Explanation / Suggested Improvement' => 3.0,

            'Answer',
            'Answer / Response' =>
                2.0,

            'Participant Code',
            'Participant Name',
            'Submitted At' =>
                1.3,

            'Count',
            'Type',
            'Event Day',
            'Wheel Spun',
            'Percentage',
            'Average Rating' =>
                0.8,

            default =>
                1.0,
        };
    }


    private function pdfValue(
        string $header,
        mixed $value
    ): string {

        if ($value === null) {
            return '';
        }


        if (
            $header === 'Percentage'
            &&
            is_numeric($value)
        ) {
            return number_format(
                (float) $value * 100,
                1
            )
                . '%';
        }


        if (
            $header === 'Average Rating'
            &&
            is_numeric($value)
        ) {
            return number_format(
                (float) $value,
                2
            );
        }


        return $this->excelValue(
            $value
        );
    }
}
