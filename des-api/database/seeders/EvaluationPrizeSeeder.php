<?php

namespace Database\Seeders;

use App\Models\EvaluationQuestion;
use App\Models\Event;
use App\Models\Prize;
use Illuminate\Database\Seeder;

class EvaluationPrizeSeeder extends Seeder
{
    public function run(): void
    {
        $event = Event::firstOrCreate(['id' => 1]);

        $ratingOptions = [
            'Outstanding',
            'Very Satisfactory',
            'Satisfactory',
            'Needs Improvement',
            'Poor',
        ];

        $questions = [
            'Quality of Technology/Topics presented on the attended event',
            'Conduciveness and Adequacy of Venue and Facilities',
            'Availability of Information and communication provided prior the event',
            'Effectivity of Audio-visuals and technical assistance during the event',
            'Opportunity provided and quality for networking with other attendees',
            'Relevance and impact of the content/theme of the RSTW',
            'Quality of the speakers/presenters/exhibitors/personnel',
            'Time allotment given for each activities of the event',
            'Overall Experience with the Event',
        ];

        foreach ($questions as $index => $text) {
            EvaluationQuestion::firstOrCreate(
                [
                    'event_id' => $event->id,
                    'question' => $text,
                ],
                [
                    'type' => 'choice',
                    'options' => $ratingOptions,
                    'allow_other' => false,
                    'required' => true,
                    'is_active' => true,
                    'sort_order' => $index + 1,
                ]
            );
        }

        EvaluationQuestion::firstOrCreate(
            [
                'event_id' => $event->id,
                'question' => 'Will you attend this event again in the future?',
            ],
            [
                'type' => 'choice',
                'options' => ['Yes', 'No', 'Maybe'],
                'allow_other' => false,
                'required' => true,
                'is_active' => true,
                'sort_order' => 10,
            ]
        );

        EvaluationQuestion::firstOrCreate(
            [
                'event_id' => $event->id,
                'question' => 'Comments and suggestions',
            ],
            [
                'type' => 'text',
                'options' => null,
                'allow_other' => false,
                'required' => true,
                'is_active' => true,
                'sort_order' => 11,
            ]
        );

        $prizes = [
            ['name' => '₱500', 'type' => 'actual', 'inventory' => 4, 'weight' => 1, 'order' => 1],
            ['name' => '₱100', 'type' => 'actual', 'inventory' => 30, 'weight' => 5, 'order' => 2],
            ['name' => '₱50', 'type' => 'actual', 'inventory' => 125, 'weight' => 10, 'order' => 3],
            ['name' => 'Ballpen', 'type' => 'actual', 'inventory' => 37, 'weight' => 15, 'order' => 4],
            ['name' => 'Ecobag', 'type' => 'actual', 'inventory' => 30, 'weight' => 15, 'order' => 5],
            ['name' => 'Notepad', 'type' => 'actual', 'inventory' => 42, 'weight' => 20, 'order' => 6],
            ['name' => 'No Prize', 'type' => 'thank_you', 'inventory' => 0, 'weight' => 50, 'order' => 7, 'unlimited' => true],
        ];

        foreach ($prizes as $row) {
            Prize::firstOrCreate(
                [
                    'event_id' => $event->id,
                    'name' => $row['name'],
                ],
                [
                    'description' => null,
                    'type' => $row['type'],
                    'initial_inventory' => $row['inventory'],
                    'current_inventory' => $row['inventory'],
                    'is_unlimited' => (bool) ($row['unlimited'] ?? false),
                    ...\App\Services\PrizeInventory::defaults($row['name'], $row['type']),
                    'sort_order' => $row['order'],
                    'is_active' => true,
                ]
            );
        }
    }
}
