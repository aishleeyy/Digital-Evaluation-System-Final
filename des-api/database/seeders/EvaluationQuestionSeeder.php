<?php

namespace Database\Seeders;

use App\Models\EvaluationQuestion;
use App\Models\Event;
use Illuminate\Database\Seeder;
use RuntimeException;

class EvaluationQuestionSeeder extends Seeder
{
    public function run(): void
    {
        /*
         * Prefer the RSTW 2026 event.
         *
         * If the event name is slightly different,
         * fall back to the first existing event.
         */
        $event = Event::query()
            ->where('name', 'like', '%2026%')
            ->orderBy('id')
            ->first();

        if (!$event) {
            $event = Event::query()
                ->orderBy('id')
                ->first();
        }

        if (!$event) {
            throw new RuntimeException(
                'No event exists. Create the RSTW event before seeding evaluation questions.'
            );
        }


        /*
         * Do NOT delete old questions.
         *
         * Existing evaluation answers may still reference them.
         * We only deactivate the old active configuration.
         */
        EvaluationQuestion::query()
            ->where('event_id', $event->id)
            ->update([
                'is_active' => false,
            ]);


        /*
        |--------------------------------------------------------------------------
        | SECTION 1 — VISIT INFORMATION
        |--------------------------------------------------------------------------
        */

        $schedule = json_decode(file_get_contents(database_path('event-setup/evaluation-schedule.json')), true, 512, JSON_THROW_ON_ERROR);
        $programOptions = array_values(array_unique(array_merge(...array_values($schedule))));

        $sectionOneQuestions = [

            [
                'question' => 'Date of Visit',

                'type' => 'choice',

                'options' => [
                    'Day 1 (October 26, 2026)',
                    'Day 2 (October 27, 2026)',
                    'Day 3 (October 28, 2026)',
                ],

                'allow_other' => false,
                'required' => true,
                'is_active' => true,
                'sort_order' => 1,
            ],


            [
                'question' => 'Event/Program Attended/Visited',

                'type' => 'choice',

                'options' => $programOptions,

                'allow_other' => false,
                'required' => true,
                'is_active' => true,
                'sort_order' => 2,
            ],


            [
                'question' => 'How did you know/hear about the 2026 Central Luzon RSTW Celebration?',

                'type' => 'choice',

                'options' => [
                    'Invitation Letter',

                    'Social Media Advertisement (Facebook/Twitter/Instagram)',

                    'Posters',

                    'Referral',

                    'News/Announcements',

                    'Others',
                ],

                'allow_other' => false,
                'required' => true,
                'is_active' => true,
                'sort_order' => 3,
            ],
        ];


        /*
        |--------------------------------------------------------------------------
        | SECTION 2 — EVENT EVALUATION
        |--------------------------------------------------------------------------
        */

        $ratingOptions = [
            'Outstanding',
            'Very Satisfactory',
            'Satisfactory',
            'Needs Improvement',
            'Poor',
        ];


        $sectionTwoQuestions = [

            [
                'question' => 'Quality of Technology/Topics presented on the attended event',

                'type' => 'choice',

                'options' => $ratingOptions,

                'allow_other' => false,
                'required' => true,
                'is_active' => true,
                'sort_order' => 4,
            ],


            [
                'question' => 'Conduciveness and Adequacy of Venue and Facilities',

                'type' => 'choice',

                'options' => $ratingOptions,

                'allow_other' => false,
                'required' => true,
                'is_active' => true,
                'sort_order' => 5,
            ],


            [
                'question' => 'Availability of Information and communication provided prior the event',

                'type' => 'choice',

                'options' => $ratingOptions,

                'allow_other' => false,
                'required' => true,
                'is_active' => true,
                'sort_order' => 6,
            ],


            [
                'question' => 'Effectivity of Audio-visuals and technical assistance (if there was any issues) during the event',

                'type' => 'choice',

                'options' => $ratingOptions,

                'allow_other' => false,
                'required' => true,
                'is_active' => true,
                'sort_order' => 7,
            ],


            [
                'question' => 'Opportunity provided and quality for networking with other attendees',

                'type' => 'choice',

                'options' => $ratingOptions,

                'allow_other' => false,
                'required' => true,
                'is_active' => true,
                'sort_order' => 8,
            ],


            [
                'question' => 'Relevance and impact of the content/theme of the RSTW',

                'type' => 'choice',

                'options' => $ratingOptions,

                'allow_other' => false,
                'required' => true,
                'is_active' => true,
                'sort_order' => 9,
            ],


            [
                'question' => 'Quality of the speakers/presenters/exhibitors/personnel',

                'type' => 'choice',

                'options' => $ratingOptions,

                'allow_other' => false,
                'required' => true,
                'is_active' => true,
                'sort_order' => 10,
            ],


            [
                'question' => 'Time allotment given for each activities of the event',

                'type' => 'choice',

                'options' => $ratingOptions,

                'allow_other' => false,
                'required' => true,
                'is_active' => true,
                'sort_order' => 11,
            ],


            [
                'question' => 'Overall Experience with the Event',

                'type' => 'choice',

                'options' => $ratingOptions,

                'allow_other' => false,
                'required' => true,
                'is_active' => true,
                'sort_order' => 12,
            ],


            [
                'question' => 'Will you attend this event again in the future?',

                'type' => 'choice',

                'options' => [
                    'Yes',
                    'No',
                ],

                'allow_other' => false,
                'required' => true,
                'is_active' => true,
                'sort_order' => 13,
            ],


            [
                'question' => 'Comments / Suggestions for future RSTW',

                'type' => 'text',

                'options' => null,

                'allow_other' => false,

                'required' => false,

                'is_active' => true,

                'sort_order' => 14,
            ],
        ];


        $questions = array_merge(
            $sectionOneQuestions,
            $sectionTwoQuestions
        );


        foreach ($questions as $question) {

            EvaluationQuestion::updateOrCreate(

                [
                    'event_id' => $event->id,
                    'question' => $question['question'],
                ],

                [
                    'type' => $question['type'],

                    'options' => $question['options'],

                    'allow_other' =>
                        $question['allow_other'],

                    'required' =>
                        $question['required'],

                    'is_active' =>
                        $question['is_active'],

                    'sort_order' =>
                        $question['sort_order'],
                ]
            );
        }


        foreach (EvaluationQuestion::where('event_id', $event->id)->where('question', 'Date of Visit')->where('is_active', true)->get() as $date) {
            $date->update(['options' => array_keys($schedule)]);
            EvaluationQuestion::where('event_id', $event->id)
                ->where('question', 'Event/Program Attended/Visited')->where('is_active', true)
                ->update(['date_question_id' => $date->id, 'programs_by_date' => json_encode($schedule)]);
        }

        $this->command?->info(
            'RSTW 2026 Evaluation Questions successfully configured.'
        );

        $this->command?->info(
            'Section 1: Visit Information — 3 questions'
        );

        $this->command?->info(
            'Section 2: Event Evaluation — 11 questions'
        );
    }
}
