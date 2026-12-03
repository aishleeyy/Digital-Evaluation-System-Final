<?php

namespace App\Services;

use App\Models\Participant;
use Illuminate\Http\Request;

class ActivityActor
{
    public function label(Request $request): string
    {
        $admin = $request->user() ?? auth()->user();
        if ($admin?->is_admin) {
            return trim((string) $admin->name) ?: 'Admin #'.$admin->id;
        }

        // Set only after session validation or successful registration/resume.
        // Never trust participant IDs/codes supplied directly in request input.
        $participant = $request->attributes->get('participant');
        if ($participant instanceof Participant) {
            return trim((string) $participant->participant_code) ?: 'Participant #'.$participant->id;
        }

        return app()->runningInConsole() && !app()->runningUnitTests()
            ? 'System' : 'Unauthenticated / system';
    }
}
