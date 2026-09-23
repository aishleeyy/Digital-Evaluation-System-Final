<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class SystemResetController extends Controller
{
    public function __invoke(Request $request)
    {
        abort_unless($request->user()?->is_admin, 403);
        $data = $request->validate([
            'password' => ['required', 'string'],
            'confirmation' => ['required', 'in:RESET EVERYTHING'],
        ]);
        if (!Hash::check($data['password'], $request->user()->password)) {
            throw ValidationException::withMessages(['password' => 'The admin password is incorrect.']);
        }
        $media = DB::transaction(function () {
            DB::table('events')->orderBy('id')->lockForUpdate()->get();
            $media = DB::table('booths')->get(['logo_url', 'image_url'])->flatMap(fn ($booth) => [$booth->logo_url, $booth->image_url])->filter()->unique()->all();
            // Explicit dependency order; no disabled foreign keys or non-transactional TRUNCATE.
            DB::table('system_state')->updateOrInsert(['key' => 'setup_reset'], ['value' => 'true']);
            DB::table('events')->update(['stopped_event_day_id' => null]);
            DB::table('evaluation_questions')->update(['date_question_id' => null]);
            foreach ([
                'admin_action_authorizations', 'admin_authorization_qrs',
                'system_launch_audits', 'event_day_archives',
                'game_attempts', 'game_sessions', 'prize_releases', 'manual_cards',
                'evaluation_booth_ratings', 'evaluation_answers', 'evaluations',
                'bingo_card_booths', 'bingo_cards', 'participant_sessions', 'participant_devices',
                'participants', 'event_required_booths', 'booths', 'prizes', 'rewards',
                'evaluation_questions', 'event_days', 'events', 'activity_logs',
            ] as $table) {
                DB::table($table)->delete();
            }
            return $media;
        });
        foreach ($media as $storedPath) {
            $path = ltrim((string) parse_url($storedPath, PHP_URL_PATH), '/');
            foreach ([public_path('booths'), storage_path('app/public/booths')] as $directory) {
                $file = realpath($directory.'/'.basename($path));
                $root = realpath($directory);
                if ($file && $root && str_starts_with($file, $root.DIRECTORY_SEPARATOR) && is_file($file)) {
                    \Illuminate\Support\Facades\File::delete($file);
                }
            }
        }
        return response()->json(['message' => 'All event setup and activity have been erased. Admin accounts were kept.']);
    }
}
