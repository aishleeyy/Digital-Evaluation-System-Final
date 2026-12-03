<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Evaluation;
use App\Models\EvaluationAnswer;
use App\Models\EvaluationQuestion;
use App\Models\ManualCard;
use App\Models\GameSession;
use App\Models\Participant;
use App\Services\BoothProgressService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class EvaluationController extends Controller
{
    private const AFFILIATIONS = [
        'Government',
        'Private Sector',
        'Academia',
        'Non-Profit / NGO',
        'Individual',
        'Other',
    ];

    public function __construct(
        private BoothProgressService $progressService
    ) {
    }

    /*
    |--------------------------------------------------------------------------
    | PARTICIPANT EVALUATION STATUS
    |--------------------------------------------------------------------------
    */

    public function status(
        Participant $participant
    ): JsonResponse {
        $progress =
            $this->progressService
                ->progress(
                    $participant
                );

        $evaluation =
            Evaluation::with(
                'gameSession'
            )
                ->where(
                    'participant_id',
                    $participant->id
                )
                ->first();

        /*
         * Older completed evaluations may not yet
         * have a GameSession.
         *
         * Make sure they can still proceed to Spin.
         */
        if (
            $evaluation
            &&
            !$evaluation->gameSession
        ) {
            $this->ensureGameSession(
                $participant,
                $evaluation
            );

            $evaluation->load(
                'gameSession'
            );
        }

        return response()->json([
            'participant_id' =>
                $participant->id,

            'participant_code' =>
                $participant
                    ->participant_code,

            'bingo_complete' =>
                (bool)
                ($progress['is_complete'] || $participant->is_plan_b),

            'evaluation_allowed' =>
                (bool) (
                    $progress['is_complete']
                    || $participant->is_plan_b
                    || $participant->evaluation_bypass_granted_at
                ),

            'evaluation_bypass_granted' =>
                (bool) $participant->evaluation_bypass_granted_at,

            'evaluation_completed' =>
                (bool)
                $evaluation,

            'evaluation_id' =>
                $evaluation?->id,

            'spin_code' =>
                $evaluation
                    ?->gameSession
                    ?->prize_code,

            'wheel_spun' =>
                (bool) (
                    $evaluation
                        ?->gameSession
                        ?->wheel_spun
                    ??
                    false
                ),
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | GET PARTICIPANT QUESTIONS
    |--------------------------------------------------------------------------
    */

    public function questions(
        Participant $participant
    ): JsonResponse {
        $progress =
            $this->progressService
                ->progress(
                    $participant
                );

        $manualCardReady =
            ManualCard::query()
                ->where('participant_id', $participant->id)
                ->where('booth_completed', true)
                ->exists();

        $planBReady =
            (bool) $participant->is_plan_b;

        $adminBypassReady =
            (bool) $participant->evaluation_bypass_granted_at;

        if (
            !$progress[
                'is_complete'
            ]
            &&
            !$manualCardReady
            &&
            !$planBReady
            &&
            !$adminBypassReady
        ) {
            return response()->json([
                'message' =>
                    'Complete your Bingo card before answering the evaluation.',
            ], 409);
        }

        $questions =
            EvaluationQuestion::query()
                ->where(
                    'event_id',
                    $participant->event_id
                )
                ->where(
                    'is_active',
                    true
                )
                ->orderBy(
                    'sort_order'
                )
                ->orderBy(
                    'id'
                )
                ->get();

        return response()->json([
            'participant' => [
                'id' =>
                    $participant->id,

                'code' =>
                    $participant
                        ->participant_code,

                'name' =>
                    $participant->name,

                'affiliation' =>
                    in_array(
                        $participant->sector,
                        self::AFFILIATIONS,
                        true
                    )
                        ?
                        $participant->sector
                        :
                        null,

                'contact_number' =>
                    $participant
                        ->contact_number,
            ],

            'affiliation_options' =>
                self::AFFILIATIONS,

            'questions' =>
                $questions,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | SUBMIT EVALUATION
    |--------------------------------------------------------------------------
    */

    public function submit(
        Request $request,
        Participant $participant,
        \App\Services\EventDayService $eventDayService
    ): JsonResponse {
        $availability = $eventDayService->getAvailabilityStatus($participant->event);
        if (!$availability['is_available']) {
            return response()->json([
                'error' => 'EVENT_UNAVAILABLE',
                'message' => $availability['message'],
                'availability' => $availability,
            ], 403);
        }

        $progress =
            $this->progressService
                ->progress(
                    $participant
                );

        $planBReady =
            (bool) $participant->is_plan_b;

        $adminBypassReady =
            (bool) $participant->evaluation_bypass_granted_at;

        if (
            !$progress[
                'is_complete'
            ]
            &&
            !$planBReady
            &&
            !$adminBypassReady
        ) {
            return response()->json([
                'message' =>
                    'Complete your Bingo card before answering the evaluation.',
            ], 409);
        }

        /*
         * Only one evaluation per participant.
         */
        $existing =
            Evaluation::with([
                'answers.question',
                'gameSession',
            ])
                ->where(
                    'participant_id',
                    $participant->id
                )
                ->first();

        if ($existing) {
            $this->ensureGameSession(
                $participant,
                $existing
            );

            $existing->load(
                'gameSession'
            );

            return response()->json(
                $this->evaluationPayload(
                    $existing
                ),
                200
            );
        }

        $data =
            $request->validate([
                /*
                 * Required Data Privacy consent.
                 */
                'privacy_consent' => [
                    'required',
                    'accepted',
                ],

                /*
                 * Personal Information
                 */
                'personal_information' => [
                    'required',
                    'array',
                ],

                'personal_information.name' => [
                    'nullable',
                    'string',
                    'max:255',
                ],

                'personal_information.affiliation' => [
                    'required',
                    'string',

                    Rule::in(
                        self::AFFILIATIONS
                    ),
                ],

                'personal_information.contact_number' => [
                    'nullable',
                    'string',
                    'regex:/^\d{11}$/',
                ],

                /*
                 * Dynamic evaluation answers.
                 */
                'answers' => [
                    'required',
                    'array',
                ],

                'answers.*.question_id' => [
                    'required',
                    'integer',
                    'distinct',
                ],

                /*
                 * Can be:
                 *
                 * string   = radio/text/rating
                 * array    = multi_choice
                 */
                'personal_information.affiliation_other' => ['nullable', 'string', 'max:255'],
                'answers.*.other_text' => ['nullable', 'string', 'max:2000'],
                'answers.*.remarks' => ['nullable', 'string', 'max:2000'],
                'answers.*.answer' => ['nullable', function ($attribute, $value, $fail) {
                    if (!is_string($value) && !is_int($value) && !is_array($value)) { $fail('Invalid answer.'); return; }
                    foreach (is_array($value) ? $value : [$value] as $item) {
                        if ((!is_string($item) && !is_int($item)) || mb_strlen((string) $item) > 10000) { $fail('Invalid answer.'); break; }
                    }
                }],
            ]);

        $questions =
            EvaluationQuestion::query()
                ->where(
                    'event_id',
                    $participant->event_id
                )
                ->where(
                    'is_active',
                    true
                )
                ->orderBy(
                    'sort_order'
                )
                ->orderBy(
                    'id'
                )
                ->get()
                ->keyBy(
                    'id'
                );

        $submitted =
            collect(
                $data[
                    'answers'
                ]
            )
                ->keyBy(
                    fn ($row) =>
                        (int)
                        $row[
                            'question_id'
                        ]
                );

        $affiliationOther = trim($data['personal_information']['affiliation_other'] ?? '');
        if ($data['personal_information']['affiliation'] === 'Other' && $affiliationOther === '') {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'personal_information.affiliation_other' => 'Please specify your affiliation.',
            ]);
        }
        foreach ($submitted as $id => $row) {
            abort_unless($questions->has($id), 422, 'Invalid evaluation question.');
        }

        /*
         * Server-side validation for every
         * active Evaluation question.
         */
        foreach (
            $questions as $question
        ) {
            $answer =
                $submitted->get(
                    $question->id
                );

            $value =
                $answer[
                    'answer'
                ]
                ??
                null;

            if (
                ($question->required || $this->isEvaluationRatingQuestion($question))
                &&
                $this->answerIsBlank(
                    $value
                )
            ) {
                return response()->json([
                    'message' =>
                        "Please answer: {$question->question}",
                ], 422);
            }

            if (
                !$this->answerIsBlank(
                    $value
                )
            ) {
                $this->validateAnswerValue(
                    $question,
                    $value
                );
                $selected = is_array($value) ? $value : [(string) $value];
                $needsOther = in_array($question->type, ['choice', 'multi_choice'], true) && collect($selected)->contains(fn ($option) => preg_match('/^others?\b/i', trim($option)));
                $needsRemarks = (in_array($question->type, ['choice', 'multi_choice'], true) && collect($selected)->contains(fn ($option) => in_array(strtolower(trim($option)), ['needs improvement', 'poor'], true)))
                    || ($question->type === 'rating' && in_array((string) $value, ['1', '2'], true));
                foreach (['other_text' => $needsOther, 'remarks' => $needsRemarks] as $field => $required) {
                    if ($required && trim($answer[$field] ?? '') === '') {
                        return response()->json(['message' => ($field === 'other_text' ? 'Please specify your other response: ' : 'Please explain what needs improvement: ').$question->question, 'question_id' => $question->id], 422);
                    }
                }
                if ($question->date_question_id) {
                    $date = $submitted->get($question->date_question_id)['answer'] ?? null;
                    $allowed = is_string($date) ? ($question->programs_by_date[$date] ?? []) : [];
                    abort_unless(count(array_diff($selected, $allowed)) === 0, 422, 'Select a program scheduled for your date of visit.');
                }
                $submitted->put($question->id, array_merge($answer, [
                    'other_text' => $needsOther ? trim($answer['other_text']) : null,
                    'remarks' => $needsRemarks ? trim($answer['remarks']) : null,
                ]));
            }
        }

        $personalInformation =
            $data[
                'personal_information'
            ]
            ??
            [];

        $evaluation =
            DB::transaction(
                function () use (
                    $participant,
                    $questions,
                    $submitted,
                    $personalInformation
                ) {
                    /*
                    |--------------------------------------------------------------------------
                    | UPDATE PARTICIPANT PERSONAL INFORMATION
                    |--------------------------------------------------------------------------
                    */

                    $participantUpdates =
                        [];

                    if (
                        array_key_exists(
                            'name',
                            $personalInformation
                        )
                    ) {
                        $name =
                            trim(
                                (string) (
                                    $personalInformation[
                                        'name'
                                    ]
                                    ??
                                    ''
                                )
                            );

                        $participantUpdates[
                            'name'
                        ] =
                            $name !== ''
                                ?
                                $name
                                :
                                null;
                    }

                    if (
                        array_key_exists(
                            'affiliation',
                            $personalInformation
                        )
                    ) {
                        $affiliation =
                            trim(
                                (string) (
                                    $personalInformation[
                                        'affiliation'
                                    ]
                                    ??
                                    ''
                                )
                            );

                        $participantUpdates[
                            'sector'
                        ] =
                            $affiliation !== ''
                                ?
                                $affiliation
                                :
                                null;
                    }

                    if (
                        array_key_exists(
                            'contact_number',
                            $personalInformation
                        )
                    ) {
                        $contactNumber =
                            trim(
                                (string) (
                                    $personalInformation[
                                        'contact_number'
                                    ]
                                    ??
                                    ''
                                )
                            );

                        $participantUpdates[
                            'contact_number'
                        ] =
                            $contactNumber !== ''
                                ?
                                $contactNumber
                                :
                                null;
                    }

                    if (
                        $participantUpdates
                        !==
                        []
                    ) {
                        $participant->update(
                            $participantUpdates
                        );

                        $participant->refresh();
                    }

                    /*
                    |--------------------------------------------------------------------------
                    | CREATE EVALUATION
                    |--------------------------------------------------------------------------
                    */

                    $evaluation =
                        Evaluation::create([
                            'participant_id' =>
                                $participant->id,

                            'affiliation_other' => ($personalInformation['affiliation'] ?? '') === 'Other' ? trim($personalInformation['affiliation_other'] ?? '') : null,
                            'overall_rating' =>
                                null,

                            'gender' =>
                                $participant->gender,

                            'age_group' =>
                                $participant
                                    ->age_group,

                            'region' =>
                                $participant->region,

                            'sector' =>
                                $participant->sector,

                            'inclusive_sectors' =>
                                null,

                            'comment' =>
                                null,

                            'privacy_consent_at' =>
                                now(),
                        ]);

                    /*
                    |--------------------------------------------------------------------------
                    | SAVE ANSWERS
                    |--------------------------------------------------------------------------
                    */

                    $answerRows = [];
                    foreach (
                        $questions as $question
                    ) {
                        $value =
                            $submitted
                                ->get(
                                    $question->id
                                )[
                                    'answer'
                                ]
                            ??
                            null;

                        if (
                            $this->answerIsBlank(
                                $value
                            )
                        ) {
                            continue;
                        }

                        $answerRows[] = [
                            'other_text' => $submitted->get($question->id)['other_text'] ?? null,
                            'remarks' => $submitted->get($question->id)['remarks'] ?? null,
                            'created_at' => now(),
                            'updated_at' => now(),
                            'evaluation_id' =>
                                $evaluation->id,

                            'evaluation_question_id' =>
                                $question->id,

                            /*
                             * Multiple selections are
                             * stored as JSON.
                             */
                            'answer' =>
                                is_array(
                                    $value
                                )
                                    ?
                                    json_encode(
                                        array_values(
                                            $value
                                        ),
                                        JSON_UNESCAPED_UNICODE
                                    )
                                    :
                                    (string)
                                    $value,
                        ];
                    }
                    if ($answerRows) {
                        EvaluationAnswer::insert($answerRows);
                    }

                    /*
                     * Create/repair the participant's
                     * one Spin-the-Wheel session.
                     */
                    $this->ensureGameSession(
                        $participant,
                        $evaluation
                    );

                    ManualCard::query()
                        ->where('participant_id', $participant->id)
                        ->update(['evaluation_completed' => true]);

                    return $evaluation
                        ->fresh([
                            'answers.question',
                            'gameSession',
                        ]);
                }
            );

        return response()->json(
            $this->evaluationPayload(
                $evaluation
            ),
            201
        );
    }

    /*
    |--------------------------------------------------------------------------
    | ADMIN EVALUATION RESPONSES
    |--------------------------------------------------------------------------
    */

    public function adminIndex(
        Request $request
    ): JsonResponse {
        $eventId =
            (int)
            $request->query(
                'event_id',
                1
            );

        $rows =
            Evaluation::query()
                ->with([
                    'participant:id,event_id,participant_code,name,created_at',
                    'answers.question:id,question,type',
                    'gameSession.prize:id,name,type',
                ])
                ->whereHas(
                    'participant',
                    fn ($query) =>
                        $query->where(
                            'event_id',
                            $eventId
                        )
                )
                ->orderByDesc(
                    'created_at'
                )
                ->get()
                ->map(
                    fn (
                        Evaluation $evaluation
                    ) => [
                        'id' =>
                            $evaluation->id,

                        'participant_id' =>
                            $evaluation
                                ->participant_id,

                        'participant_code' =>
                            $evaluation
                                ->participant
                                ?->participant_code,

                        'participant_name' =>
                            $evaluation
                                ->participant
                                ?->name,

                        'affiliation_other' => $evaluation->affiliation_other,
                        'submitted_at' =>
                            $evaluation
                                ->created_at,

                        /*
                         * Multi-choice JSON is converted
                         * to normal readable text.
                         */
                        'answers' =>
                            $evaluation
                                ->answers
                                ->map(
                                    fn ($answer) => [
                                        'question_id' =>
                                            $answer
                                                ->evaluation_question_id,

                                        'question' =>
                                            $answer
                                                ->question
                                                ?->question,

                                        'type' =>
                                            $answer
                                                ->question
                                                ?->type,

                                        'other_text' => $answer->other_text,
                                        'remarks' => $answer->remarks,
                                        'answer' =>
                                            $this
                                                ->displayAnswer(
                                                    $answer
                                                        ->answer
                                                ),
                                    ]
                                )
                                ->values(),

                        'wheel_spun' =>
                            (bool) (
                                $evaluation
                                    ->gameSession
                                    ?->wheel_spun
                                ??
                                false
                            ),

                        'prize' =>
                            $evaluation
                                ->gameSession
                                ?->prize
                                ?->type
                            ===
                            'thank_you'
                                ?
                                'No Prize'
                                :
                                $evaluation
                                    ->gameSession
                                    ?->prize
                                    ?->name,

                        'prize_type' =>
                            $evaluation
                                ->gameSession
                                ?->prize
                                ?->type,
                    ]
                );

        return response()->json(
            $rows
        );
    }

    /*
    |--------------------------------------------------------------------------
    | ADMIN QUESTION CRUD
    |--------------------------------------------------------------------------
    */

    public function adminQuestions(
        Request $request
    ): JsonResponse {
        $eventId =
            (int)
            $request->query(
                'event_id',
                1
            );

        return response()->json(
            EvaluationQuestion::query()
                ->where(
                    'event_id',
                    $eventId
                )
                ->orderBy(
                    'sort_order'
                )
                ->orderBy(
                    'id'
                )
                ->get()
        );
    }

    public function storeQuestion(
        Request $request
    ): JsonResponse {
        $data =
            $this->questionData(
                $request
            );

        $question =
            EvaluationQuestion::create(
                $data
            );

        return response()->json(
            $question,
            201
        );
    }

    public function updateQuestion(
        Request $request,
        EvaluationQuestion $question
    ): JsonResponse {
        $data = $this->questionData($request);
        if (EvaluationQuestion::where('date_question_id', $question->id)->exists()) {
            abort_unless($data['type'] === 'choice' && $data['is_active'] && $data['event_id'] == $question->event_id && !$data['date_question_id'], 422, 'This question supplies dates for a program schedule and must remain an active single-choice question in the same event.');
        }
        $question->update($data);

        return response()->json(
            $question->fresh()
        );
    }

    public function destroyQuestion(
        EvaluationQuestion $question
    ): JsonResponse {
        abort_if(EvaluationQuestion::where('date_question_id', $question->id)->exists(), 422, 'Remove this question from program schedules before deactivating it.');
        /*
         * Preserve historical reports.
         */
        if (
            $question
                ->answers()
                ->exists()
        ) {
            $question->update([
                'is_active' =>
                    false,
            ]);

            return response()->json([
                'message' =>
                    'Question has existing responses, so it was deactivated instead of deleted.',

                'question' =>
                    $question->fresh(),
            ]);
        }

        app(\App\Services\EventDataArchive::class)->archiveModel($question, 'evaluation_question_removed');
        $question->delete();

        return response()->json([
            'success' =>
                true,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | QUESTION VALIDATION
    |--------------------------------------------------------------------------
    */

    private function questionData(
        Request $request
    ): array {
        $data =
            $request->validate([
                'event_id' => [
                    'required',
                    'exists:events,id',
                ],

                'question' => [
                    'required',
                    'string',
                    'max:1000',
                ],

                'type' => [
                    'required',

                    Rule::in([
                        'rating',
                        'choice',
                        'multi_choice',
                        'text',
                    ]),
                ],

                'date_question_id' => ['nullable', 'integer', Rule::exists('evaluation_questions', 'id')->where('event_id', $request->input('event_id'))],
                'programs_by_date' => ['nullable', 'array'],
                'programs_by_date.*' => ['array'],
                'programs_by_date.*.*' => ['string', 'max:255'],
                'options' => [
                    'nullable',
                    'array',
                ],

                'options.*' => [
                    'string',
                    'max:255',
                ],

                'allow_other' => [
                    'sometimes',
                    'boolean',
                ],

                'required' => [
                    'sometimes',
                    'boolean',
                ],

                'is_active' => [
                    'sometimes',
                    'boolean',
                ],

                'sort_order' => [
                    'nullable',
                    'integer',
                    'min:0',
                ],
            ]);

        if (!empty($data['date_question_id'])) {
            $dateQuestion = EvaluationQuestion::find($data['date_question_id']);
            abort_unless(in_array($data['type'], ['choice', 'multi_choice'], true) && $dateQuestion->type === 'choice' && $dateQuestion->is_active && !$dateQuestion->date_question_id, 422, 'Choose an active date question with single-choice options.');
            abort_if((int) $request->route('question')?->id === (int) $dateQuestion->id, 422, 'A question cannot depend on itself.');
            foreach ($data['programs_by_date'] ?? [] as $date => $programs) {
                abort_unless(in_array($date, $dateQuestion->options ?? [], true), 422, 'The schedule contains an invalid visit date.');
                abort_unless(count(array_diff($programs, $data['options'] ?? [])) === 0, 422, 'The schedule contains a program that is not in the options list.');
            }
        } else {
            $data['date_question_id'] = null;
            $data['programs_by_date'] = null;
        }

        $usesOptions =
            in_array(
                $data[
                    'type'
                ],
                [
                    'choice',
                    'multi_choice',
                ],
                true
            );

        $data[
            'options'
        ] =
            $usesOptions
                ?
                array_values(
                    array_filter(
                        $data[
                            'options'
                        ]
                        ??
                        []
                    )
                )
                :
                null;

        $data[
            'allow_other'
        ] =
            (bool) (
                $data[
                    'allow_other'
                ]
                ??
                false
            );

        $data[
            'required'
        ] =
            (bool) (
                $data[
                    'required'
                ]
                ??
                true
            );

        $data[
            'is_active'
        ] =
            (bool) (
                $data[
                    'is_active'
                ]
                ??
                true
            );

        $data[
            'sort_order'
        ] =
            (int) (
                $data[
                    'sort_order'
                ]
                ??
                0
            );

        return $data;
    }

    /*
    |--------------------------------------------------------------------------
    | ANSWER VALIDATION
    |--------------------------------------------------------------------------
    */

    private function validateAnswerValue(EvaluationQuestion $question, mixed $value): void
    {
        if ($question->type === 'rating') {
            abort_unless(is_string($value) || is_int($value), 422, 'Invalid evaluation rating.');
            abort_unless(in_array((string) $value, ['1', '2', '3', '4', '5'], true), 422, 'Rating answers must be from 1 to 5.');
            return;
        }

        if ($question->type === 'text') {
            abort_unless(is_string($value), 422, 'Enter a text response for this question.');
            return;
        }

        if ($question->type === 'choice') {
            abort_unless(is_string($value), 422, 'Only one option can be selected for this question.');
            $selected = [$value];
        } else {
            abort_unless(is_array($value), 422, 'Select one or more valid options for this question.');
            $selected = $value;
        }

        $allowed = array_merge($question->options ?? [], $question->allow_other ? ['Others'] : []);
        foreach ($selected as $option) {
            abort_unless(is_string($option) && in_array($option, $allowed, true), 422, 'Invalid evaluation choice.');
        }
    }

    private function isEvaluationRatingQuestion(EvaluationQuestion $question): bool
    {
        if ($question->type === 'rating') return true;
        if ($question->type !== 'choice') return false;
        $scale = ['outstanding', 'very satisfactory', 'satisfactory', 'needs improvement', 'poor'];
        $options = collect($question->options ?? [])->map(fn ($option) => mb_strtolower(trim((string) $option)));
        return $options->count() >= 3 && $options->every(fn ($option) => in_array($option, $scale, true));
    }

    private function answerIsBlank(
        mixed $value
    ): bool {
        if (
            $value === null
        ) {
            return true;
        }

        if (
            is_array(
                $value
            )
        ) {
            return count(
                array_filter(
                    $value,
                    fn ($item) =>
                        trim(
                            (string)
                            $item
                        )
                        !==
                        ''
                )
            )
            ===
            0;
        }

        return trim(
            (string)
            $value
        )
        ===
        '';
    }

    /*
     * Converts:
     *
     * ["Opening Ceremony","Project Showcase"]
     *
     * to:
     *
     * Opening Ceremony, Project Showcase
     */
    private function displayAnswer(
        ?string $answer
    ): string {
        if (
            $answer === null
            ||
            trim(
                $answer
            )
            ===
            ''
        ) {
            return '';
        }

        $decoded =
            json_decode(
                $answer,
                true
            );

        if (
            json_last_error()
            ===
            JSON_ERROR_NONE
            &&
            is_array(
                $decoded
            )
        ) {
            return implode(
                ', ',
                array_map(
                    'strval',
                    $decoded
                )
            );
        }

        return $answer;
    }

    /*
    |--------------------------------------------------------------------------
    | GAME SESSION
    |--------------------------------------------------------------------------
    */

    private function ensureGameSession(
        Participant $participant,
        Evaluation $evaluation
    ): GameSession {
        $session =
            GameSession::firstOrCreate(
                [
                    'participant_id' =>
                        $participant->id,
                ],
                [
                    'evaluation_id' =>
                        $evaluation->id,

                    'wheel_spun' =>
                        false,

                    'prize_code' =>
                        strtoupper(
                            Str::random(
                                20
                            )
                        ),

                    'claim_status' =>
                        'ELIGIBLE',
                ]
            );

        /*
         * Repair an older GameSession that may
         * already exist without evaluation_id.
         */
        $updates =
            [];

        if (
            !$session
                ->evaluation_id
        ) {
            $updates[
                'evaluation_id'
            ] =
                $evaluation->id;
        }

        if (
            !$session
                ->prize_code
        ) {
            $updates[
                'prize_code'
            ] =
                strtoupper(
                    Str::random(
                        20
                    )
                );
        }

        if (
            $updates !==
            []
        ) {
            $session->update(
                $updates
            );

            $session->refresh();
        }

        return $session;
    }

    /*
    |--------------------------------------------------------------------------
    | RESPONSE
    |--------------------------------------------------------------------------
    */

    private function evaluationPayload(
        Evaluation $evaluation
    ): array {
        $evaluation->loadMissing([
            'answers.question',
            'gameSession',
        ]);

        return [
            'success' =>
                true,

            'evaluation_completed' =>
                true,

            'evaluation_id' =>
                $evaluation->id,

            'participant_id' =>
                $evaluation
                    ->participant_id,

            'spin_code' =>
                $evaluation
                    ->gameSession
                    ?->prize_code,

            'wheel_spun' =>
                (bool) (
                    $evaluation
                        ->gameSession
                        ?->wheel_spun
                    ??
                    false
                ),

            'message' =>
                'Evaluation submitted successfully. You may now proceed to the Spin the Wheel.',
        ];
    }
}
