<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\EventDay;
use App\Models\Participant;
use App\Services\PrizeReleaseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PrizeController extends Controller
{
    /**
     * Official prize choices.
     */
    public const PRIZE_OPTIONS = [

        'Load ₱20',

        'Load ₱50',

        'Load ₱100',

        'Load ₱500',

        'Bookmark',

        'No Prize',
    ];

    public function __construct(
        private PrizeReleaseService $prizeReleaseService
    ) {
    }

    public function release(
        Request $request,
        Participant $participant
    ): JsonResponse {

        $data =
            $request->validate(
                [

                    'event_day_id' => [
                        'nullable',
                        'exists:event_days,id',
                    ],

                    /*
                     * Admin must choose one of the
                     * official dropdown values.
                     */
                    'prize_name' => [
                        'required',
                        'string',
                        Rule::in(
                            self::PRIZE_OPTIONS
                        ),
                    ],
                ],

                [
                    'prize_name.required' =>
                        'Please select a prize result.',

                    'prize_name.in' =>
                        'Please select a valid prize from the list.',
                ]
            );

        $eventDay =
            !empty(
                $data['event_day_id']
            )

                ? EventDay::find(
                    $data['event_day_id']
                )

                : null;

        $prizeName =
            trim(
                $data['prize_name']
            );

        try {

            $release =
                $this
                    ->prizeReleaseService
                    ->release(

                        $participant,

                        $request->user(),

                        $eventDay,

                        $prizeName
                    );

        } catch (
            \RuntimeException $exception
        ) {

            return response()->json(
                [
                    'message' =>
                        $exception->getMessage(),
                ],
                409
            );
        }

        return response()->json([

            'success' =>
                true,

            'message' =>
                "Prize result '{$release->prize_name}' saved successfully.",

            'prize' => [

                'name' =>
                    $release
                        ->prize_name,

                'status' =>
                    $release
                        ->status,

                'released_at' =>
                    $release
                        ->released_at,

                'released_by_admin_id' =>
                    $release
                        ->released_by_admin_id,
            ],
        ]);
    }
}