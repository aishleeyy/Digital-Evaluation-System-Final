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

                'options' => [
                    'Opening Ceremony',

                    'Project Showcase',

                    'Lunch with the Press',

                    'SmarteKTalkS on Additive Manufacturing (Advanced Manufacturing Center) for PamSU students Day 1 (Lecture)',

                    'Official Opening of the Curiosity Carnival CL: Science for the Youth',

                    'Launching of DOST Pampanga iHub',

                    'Project Launching of Smart Traffic Management System and Bright City SSC Journey Dinner Engagement with the DOST Officials',

                    'International Conference on Research in Artificial Intelligence, Technology, and Engineering (ICREAITE 2026) Day 1',

                    'Science Career System Plenary Session: "Be a Career Scientist!" in Central Luzon',

                    'Ready-CEST Go',

                    'SmarteKTalkS on Additive Manufacturing for PamSU students Day 2 (Printing Competition)',

                    'Mt. Pinatubo 35 Years Hence: A Night of Technology-driven Resilience at the Villa Bacolor with the DOST Officials',

                    'Tara, Usap SETUP Tayo!',

                    'ICREAITE Awarding & Closing Ceremonies, RSTW Hosting Turnover Ceremony',

                    'PRAISE CL Ceremonies',
                ],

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

                /*
                 * The PDF provides a comment field but
                 * does not indicate that it must be required.
                 */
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


        $dates = ['Day 1 (October 26, 2026)', 'Day 2 (October 27, 2026)', 'Day 3 (October 28, 2026)'];
        foreach (\Illuminate\Support\Facades\DB::table('evaluation_questions')->where('event_id', $event->id)->where('question', 'Date of Visit')->where('is_active', true)->get() as $date) {
            $program = \Illuminate\Support\Facades\DB::table('evaluation_questions')->where('event_id', $date->event_id)
                ->where('question', 'Event/Program Attended/Visited')->where('is_active', true)->first();
            if (!$program) continue;
            $options = json_decode($program->options, true) ?? [];
            if (count($options) !== 15 || $options[0] !== 'Opening Ceremony' || $options[14] !== 'PRAISE CL Ceremonies') continue;
            \Illuminate\Support\Facades\DB::table('evaluation_questions')->where('id', $date->id)->update(['options' => json_encode($dates)]);
            \Illuminate\Support\Facades\DB::table('evaluation_questions')->where('id', $program->id)->update([
                'date_question_id' => $date->id,
                'programs_by_date' => json_encode([
                    $dates[0] => array_slice($options, 0, 7),
                    $dates[1] => array_slice($options, 7, 5),
                    $dates[2] => array_slice($options, 12),
                ]),
            ]);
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