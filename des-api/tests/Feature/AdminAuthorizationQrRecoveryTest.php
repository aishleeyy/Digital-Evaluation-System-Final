<?php

namespace Tests\Feature;

use App\Models\AdminAuthorizationQr;
use App\Services\AdminAuthorizationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Tests\TestCase;

class AdminAuthorizationQrRecoveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_corrupt_or_old_key_qr_is_rotated_automatically(): void
    {
        $record = AdminAuthorizationQr::create([
            'scope' => 'shared',
            'token_hash' => hash('sha256', 'unreadable-old-token'),
            'token_encrypted' => 'payload-encrypted-with-an-old-app-key',
            'rotated_at' => null,
        ]);

        $payload = app(AdminAuthorizationService::class)->sharedQrPayload();

        $record->refresh();

        $this->assertStringStartsWith('DOST-RSTW-AUTH-', $payload['qr_value']);
        $this->assertSame(
            $payload['qr_value'],
            Crypt::decryptString($record->token_encrypted)
        );
        $this->assertSame(
            hash('sha256', $payload['qr_value']),
            $record->token_hash
        );
        $this->assertNotNull($record->rotated_at);
    }
}
