<?php

namespace App\Services;

use App\Models\Booth;
use App\Models\BoothQrCode;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class BoothQrService
{
    public function generateForBooth(Booth $booth): BoothQrCode
    {
        $booth->qrCode()?->delete();

        $token = Str::random(32);
        $signature = $this->sign($booth->id, $token);

        return $booth->qrCode()->create([
            'booth_id' => $booth->id,
            'token' => $token,
            'signature' => $signature,
            'is_active' => true,
        ]);
    }

    public function verify(int $boothId, string $token, string $signature): ?Booth
    {
        $expectedSignature = $this->sign($boothId, $token);

        if (! hash_equals($expectedSignature, $signature)) {
            return null;
        }

        $qrCode = BoothQrCode::where('booth_id', $boothId)
            ->where('token', $token)
            ->where('is_active', true)
            ->first();

        if (! $qrCode) {
            return null;
        }

        return $qrCode->booth;
    }

    private function sign(int $boothId, string $token): string
    {
        return hash_hmac('sha256', $boothId . '|' . $token, config('app.key'));
    }
}