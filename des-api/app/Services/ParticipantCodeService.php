<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Participant;

class ParticipantCodeService
{
    // Excludes visually ambiguous characters (0/O, 1/I/L) so staff can type it off a phone screen.
    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
    private const LENGTH = 6;

    public function generateFor(Event $event): string
    {
        do {
            $code = $this->randomCode();
        } while ($this->codeExists($event, $code));

        return $code;
    }

    public function findByCode(Event $event, string $code): ?Participant
    {
        $normalized = strtoupper(trim($code));

        return Participant::where('event_id', $event->id)
            ->whereRaw('UPPER(participant_code) = ?', [$normalized])
            ->first();
    }

    private function codeExists(Event $event, string $code): bool
    {
        return Participant::where('event_id', $event->id)
            ->whereRaw('UPPER(participant_code) = ?', [$code])
            ->exists();
    }

    private function randomCode(): string
    {
        $alphabet = self::ALPHABET;
        $max = strlen($alphabet) - 1;
        $code = '';

        for ($i = 0; $i < self::LENGTH; $i++) {
            $code .= $alphabet[random_int(0, $max)];
        }

        return $code;
    }
}
