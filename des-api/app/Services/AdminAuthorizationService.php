<?php

namespace App\Services;

use App\Models\AdminActionAuthorization;
use App\Models\AdminAuthorizationQr;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

class AdminAuthorizationService
{
    public const ACTION_MANUAL_CREATE = 'manual_card.create';
    public const ACTION_MANUAL_UPDATE = 'manual_card.update';
    public const ACTION_MANUAL_DELETE = 'manual_card.delete';
    public const ACTION_ADMIN_CREATE = 'admin.create';
    public const ACTION_ADMIN_UPDATE = 'admin.update';
    public const ACTION_ADMIN_DELETE = 'admin.delete';
    public const ACTION_PARTICIPANT_EVALUATION_BYPASS = 'participant.evaluation_bypass';
    public const ACTION_EVENT_DAY_CREATE = 'event_day.create';

    public const ALLOWED_ACTIONS = [
        self::ACTION_MANUAL_CREATE,
        self::ACTION_MANUAL_UPDATE,
        self::ACTION_MANUAL_DELETE,
        self::ACTION_ADMIN_CREATE,
        self::ACTION_ADMIN_UPDATE,
        self::ACTION_ADMIN_DELETE,
        self::ACTION_PARTICIPANT_EVALUATION_BYPASS,
        self::ACTION_EVENT_DAY_CREATE,
    ];

    public function sharedQrPayload(): array
    {
        $record = $this->getOrCreateSharedQr();

        $plainValue = $this->decryptOrRotateSharedQr($record);

        return [
            'qr_value' => $plainValue,
            'label' => 'RSTW Shared Admin Authorization QR',
            'created_at' => $record->fresh()->created_at,
            'rotated_at' => $record->fresh()->rotated_at,
        ];
    }

    /**
     * Recover automatically when APP_KEY changed after the shared QR was
     * created. The old encrypted value can no longer be trusted or decrypted,
     * so replace both its plaintext-derived hash and encrypted payload.
     */
    private function decryptOrRotateSharedQr(
        AdminAuthorizationQr $record
    ): string {
        try {
            return Crypt::decryptString($record->token_encrypted);
        } catch (DecryptException) {
            return DB::transaction(function () use ($record): string {
                $locked = AdminAuthorizationQr::query()
                    ->whereKey($record->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                // Another request may already have repaired the record.
                try {
                    return Crypt::decryptString($locked->token_encrypted);
                } catch (DecryptException) {
                    $plainToken = 'DOST-RSTW-AUTH-' . Str::random(64);

                    $locked->update([
                        'token_hash' => hash('sha256', $plainToken),
                        'token_encrypted' => Crypt::encryptString($plainToken),
                        'rotated_at' => now(),
                    ]);

                    return $plainToken;
                }
            });
        }
    }

    public function validateSharedQr(
        User $user,
        string $scannedValue,
        string $action,
        ?int $targetId = null,
    ): array {
        if (!in_array($action, self::ALLOWED_ACTIONS, true)) {
            throw new HttpException(422, 'Unsupported authorization action.');
        }

        $record = $this->getOrCreateSharedQr();
        $scannedHash = hash('sha256', trim($scannedValue));

        if (!hash_equals($record->token_hash, $scannedHash)) {
            throw new HttpException(403, 'Invalid or unauthorized QR code.');
        }

        $plainTicket = 'RSTW-ACTION-' . Str::random(64);
        $expiresAt = now()->addMinutes(2);

        AdminActionAuthorization::create([
            'user_id' => $user->id,
            'action' => $action,
            'target_type' => $this->targetTypeFor($action),
            'target_id' => $targetId,
            'token_hash' => hash('sha256', $plainTicket),
            'expires_at' => $expiresAt,
        ]);

        return [
            'authorization_token' => $plainTicket,
            'expires_at' => $expiresAt,
        ];
    }

    public function consumeOrFail(
        Request $request,
        string $action,
        ?int $targetId = null,
    ): void {
        $plainTicket = trim((string) $request->header('X-Admin-Authorization', ''));

        if ($plainTicket === '') {
            throw new HttpException(403, 'Shared QR authorization is required for this action.');
        }

        $user = $request->user();

        if (!$user) {
            throw new HttpException(401, 'Admin authentication is required.');
        }

        $tokenHash = hash('sha256', $plainTicket);
        $targetType = $this->targetTypeFor($action);

        $authorized = false;

        DB::transaction(function () use (
            $user,
            $action,
            $targetType,
            $targetId,
            $tokenHash,
            &$authorized,
        ) {
            $ticket = AdminActionAuthorization::query()
                ->where('user_id', $user->id)
                ->where('action', $action)
                ->where('token_hash', $tokenHash)
                ->whereNull('used_at')
                ->where('expires_at', '>', now())
                ->where(function ($query) use ($targetType, $targetId) {
                    if ($targetType === null) {
                        $query->whereNull('target_type');
                    } else {
                        $query->where('target_type', $targetType);
                    }

                    if ($targetId === null) {
                        $query->whereNull('target_id');
                    } else {
                        $query->where('target_id', $targetId);
                    }
                })
                ->lockForUpdate()
                ->first();

            if (!$ticket) {
                return;
            }

            $ticket->update([
                'used_at' => now(),
            ]);

            $authorized = true;
        });

        if (!$authorized) {
            throw new HttpException(403, 'QR authorization is invalid, expired, or already used. Please scan the shared Authorization QR again.');
        }
    }

    private function getOrCreateSharedQr(): AdminAuthorizationQr
    {
        $record = AdminAuthorizationQr::query()->where('scope', 'shared')->first();

        if ($record) {
            return $record;
        }

        return DB::transaction(function () {
            $existing = AdminAuthorizationQr::query()
                ->where('scope', 'shared')
                ->lockForUpdate()
                ->first();

            if ($existing) {
                return $existing;
            }

            $plainToken = 'DOST-RSTW-AUTH-' . Str::random(64);

            return AdminAuthorizationQr::create([
                'scope' => 'shared',
                'token_hash' => hash('sha256', $plainToken),
                'token_encrypted' => Crypt::encryptString($plainToken),
                'rotated_at' => now(),
            ]);
        });
    }

    private function targetTypeFor(string $action): ?string
    {
        return match ($action) {
            self::ACTION_MANUAL_UPDATE,
            self::ACTION_MANUAL_DELETE => 'manual_card',

            self::ACTION_ADMIN_UPDATE,
            self::ACTION_ADMIN_DELETE => 'admin',

            self::ACTION_PARTICIPANT_EVALUATION_BYPASS => 'participant',

            default => null,
        };
    }
}
