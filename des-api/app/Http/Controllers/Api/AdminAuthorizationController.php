<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ManualCard;
use App\Models\Participant;
use App\Models\User;
use App\Services\AdminAuthorizationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminAuthorizationController extends Controller
{
    public function __construct(
        private AdminAuthorizationService $authorizationService,
    ) {
    }

    /**
     * The real shared Authorization QR is not
     * returned until the password is correct.
     */
    public function showSharedQr(
        Request $request
    ): JsonResponse {
        $data =
            $request->validate([
                'password' => [
                    'required',
                    'string',
                    'max:255',
                ],
            ]);

        /*
         * Preferred:
         *
         * config/admin_authorization.php
         *
         * Fallback:
         *
         * des-api/.env
         *
         * ADMIN_QR_VIEW_PASSWORD=AdminDostEval!
         */
        $configuredPassword =
            (string)
            config(
                'admin_authorization.qr_view_password',
                ''
            );

        /*
         * This fallback means your password
         * will still work even if your existing
         * config file does not yet contain
         * qr_view_password.
         */
        if (
            $configuredPassword ===
            ''
        ) {
            $configuredPassword =
                (string)
                env(
                    'ADMIN_QR_VIEW_PASSWORD',
                    ''
                );
        }

        if (
            $configuredPassword ===
            ''
        ) {
            return response()->json(
                [
                    'message' =>
                        'Authorization QR view password is not configured.',
                ],
                500
            );
        }

        if (
            !hash_equals(
                $configuredPassword,
                (string)
                $data['password']
            )
        ) {
            return response()->json(
                [
                    'message' =>
                        'Incorrect Authorization QR password.',
                ],
                403
            );
        }

        return response()->json(
            $this
                ->authorizationService
                ->sharedQrPayload()
        );
    }

    public function authorizeAction(
        Request $request
    ): JsonResponse {
        $data =
            $request->validate([
                'qr_value' => [
                    'required',
                    'string',
                    'max:500',
                ],

                'action' => [
                    'required',

                    Rule::in(
                        AdminAuthorizationService::ALLOWED_ACTIONS
                    ),
                ],

                'target_id' => [
                    'nullable',
                    'integer',
                    'min:1',
                ],
            ]);

        $action =
            $data[
                'action'
            ];

        $targetId =
            isset(
                $data[
                    'target_id'
                ]
            )

                ?

                (int)
                $data[
                    'target_id'
                ]

                :

                null;

        /*
         * Validate Manual Card targets.
         */
        if (
            in_array(
                $action,
                [
                    AdminAuthorizationService::ACTION_MANUAL_UPDATE,
                    AdminAuthorizationService::ACTION_MANUAL_DELETE,
                ],
                true
            )
        ) {
            if (
                !$targetId
                ||
                !ManualCard::query()
                    ->whereKey(
                        $targetId
                    )
                    ->exists()
            ) {
                return response()->json(
                    [
                        'message' =>
                            'Manual Card not found.',
                    ],
                    404
                );
            }
        }

        /*
         * Validate Admin targets.
         */
        if (
            in_array(
                $action,
                [
                    AdminAuthorizationService::ACTION_ADMIN_UPDATE,
                    AdminAuthorizationService::ACTION_ADMIN_DELETE,
                ],
                true
            )
        ) {
            if (
                !$targetId
                ||
                !User::query()
                    ->whereKey(
                        $targetId
                    )
                    ->where(
                        'is_admin',
                        true
                    )
                    ->exists()
            ) {
                return response()->json(
                    [
                        'message' =>
                            'Admin not found.',
                    ],
                    404
                );
            }
        }

        if (
            $action === AdminAuthorizationService::ACTION_PARTICIPANT_EVALUATION_BYPASS
            && (
                !$targetId
                || !Participant::query()->whereKey($targetId)->exists()
            )
        ) {
            return response()->json(
                ['message' => 'Participant not found.'],
                404
            );
        }

        $ticket =
            $this
                ->authorizationService
                ->validateSharedQr(
                    $request->user(),
                    $data[
                        'qr_value'
                    ],
                    $action,
                    $targetId,
                );

        return response()->json([
            'authorized' =>
                true,

            'message' =>
                'Authorization confirmed.',

            ...$ticket,
        ]);
    }
}
