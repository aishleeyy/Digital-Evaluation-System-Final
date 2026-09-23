<?php
namespace Tests\Feature;

use App\Models\{BingoCard, BingoCardBooth, Booth, Evaluation, EvaluationAnswer, EvaluationQuestion, Event, EventDay, GameSession, Participant, Prize, User};
use App\Services\DashboardStatistics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class EventIntegrityTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $admin = User::factory()->create(['is_admin' => true, 'password' => 'reset-secret']);
        Sanctum::actingAs($admin);
        return $admin;
    }

    private function event(): Event
    {
        return Event::create(['name' => 'Integrity Event', 'status' => 'active', 'start_date' => now()->toDateString(), 'end_date' => now()->addDays(2)->toDateString()]);
    }

    public function test_all_setup_routes_are_locked_while_live(): void
    {
        $this->admin();
        $event = $this->event();
        $booth = Booth::create(['event_id' => $event->id, 'booth_name' => 'History Booth']);
        $prize = Prize::create(['event_id' => $event->id, 'name' => 'Prize']);
        $question = EvaluationQuestion::create(['event_id' => $event->id, 'question' => 'Rating']);
        $day = EventDay::create(['event_id' => $event->id, 'day_number' => 1, 'event_date' => now()->toDateString(), 'status' => 'ARCHIVED']);
        foreach ([Event::SYSTEM_LIVE] as $status) {
            $event->update(['system_status' => $status, 'launched_at' => now(), 'is_live' => $status === Event::SYSTEM_LIVE]);
            foreach ([
                ['POST', '/booths'], ['PUT', '/booths/'.$booth->id], ['DELETE', '/booths/'.$booth->id],
                ['POST', '/prizes'], ['PUT', '/prizes/'.$prize->id], ['DELETE', '/prizes/'.$prize->id],
                ['PUT', '/events/settings'], ['DELETE', '/events/'.$event->id], ['POST', '/events'],
                ['PUT', '/evaluation-questions/'.$question->id], ['POST', '/evaluation-questions'],
                ['DELETE', '/evaluation-questions/'.$question->id], ['DELETE', '/event-days/'.$day->id],
            ] as [$method, $url]) {
                $this->json($method, '/api/admin'.$url)->assertStatus(409)->assertJsonPath('error', 'EVENT_SETUP_LOCKED');
            }
            $this->getJson('/api/event/settings')->assertJsonPath('setup_locked', true);
        }
        $this->getJson('/api/admin/prizes?event_id='.$event->id)->assertOk();
        $this->assertDatabaseCount('booths', 1);
    }

    public function test_stopping_unlocks_setup_and_relaunching_locks_it_again(): void
    {
        $this->admin();
        $event = $this->event();
        $event->update(['system_status' => Event::SYSTEM_STOPPED, 'is_live' => false, 'launched_at' => now()]);
        $booth = Booth::create(['event_id' => $event->id, 'booth_name' => 'Editable while stopped']);
        $this->getJson('/api/event/settings')->assertJsonPath('setup_locked', false);
        $this->putJson('/api/admin/events/settings', ['name' => 'Updated while stopped'])->assertOk();
        $this->deleteJson('/api/admin/booths/'.$booth->id)->assertOk();
        $this->assertSoftDeleted('booths', ['id' => $booth->id]);
        $event->update(['system_status' => Event::SYSTEM_LIVE, 'is_live' => true]);
        $this->getJson('/api/event/settings')->assertJsonPath('setup_locked', true);
        $this->putJson('/api/admin/events/settings', ['name' => 'Blocked'])->assertStatus(409);
    }

    public function test_deleting_booth_preserves_visits_ratings_and_exports(): void
    {
        $this->admin();
        $event = $this->event();
        $booth = Booth::create(['event_id' => $event->id, 'booth_name' => 'Archived Science Booth']);
        $participant = Participant::create(['event_id' => $event->id, 'participant_code' => 'HISTORY1']);
        $card = BingoCard::create(['participant_id' => $participant->id]);
        $visit = BingoCardBooth::create(['bingo_card_id' => $card->id, 'booth_id' => $booth->id, 'status' => 'completed', 'completed_at' => now()]);
        $evaluation = Evaluation::create(['participant_id' => $participant->id]);
        DB::table('evaluation_booth_ratings')->insert(['evaluation_id' => $evaluation->id, 'booth_id' => $booth->id, 'rating' => 5]);
        $this->deleteJson('/api/admin/booths/'.$booth->id)->assertOk();
        $this->assertSoftDeleted('booths', ['id' => $booth->id]);
        $this->assertDatabaseCount('bingo_card_booths', 1);
        $this->assertDatabaseCount('evaluation_booth_ratings', 1);
        $this->assertSame('Archived Science Booth', $visit->fresh()->booth->booth_name);
        $this->getJson('/api/admin/reports/filter-options?event_id='.$event->id)->assertJsonFragment(['booth_name' => 'Archived Science Booth']);
        foreach (['booths', 'booth-summary', 'activity-log'] as $report) {
            $response = $this->get('/api/admin/reports/'.$report.'.xlsx?event_id='.$event->id)->assertOk();
            $sheet = IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray();
            $this->assertStringContainsString('Archived Science Booth', json_encode($sheet));
        }
        $this->assertDatabaseHas('activity_logs', ['subject_type' => 'Booth', 'subject_id' => $booth->id, 'action' => 'deleted']);
    }

    public function test_odds_and_finite_thank_you_inventory(): void
    {
        $this->admin();
        $event = $this->event();
        $payload = ['event_id' => $event->id, 'name' => 'Thank You', 'type' => 'thank_you', 'initial_inventory' => 3, 'current_inventory' => 3];
        $id = $this->postJson('/api/admin/prizes', $payload)->assertCreated()->assertJsonPath('is_unlimited', false)->json('id');
        $actual = Prize::create(['event_id' => $event->id, 'name' => 'Gift', 'initial_inventory' => 1, 'current_inventory' => 1, 'probability_weight' => 999]);
        $this->getJson('/api/admin/prizes?event_id='.$event->id)->assertOk()->assertJsonFragment(['probability_percent' => 75])->assertJsonFragment(['probability_percent' => 25]);
        $this->postJson('/api/admin/prizes', $payload + ['is_unlimited' => true])->assertUnprocessable();
        $this->postJson('/api/admin/prizes', array_replace($payload, ['current_inventory' => 4]))->assertUnprocessable();
        $actual->update(['is_active' => false]);
        $event->update(['is_live' => true, 'system_status' => Event::SYSTEM_LIVE]);
        EventDay::create(['event_id' => $event->id, 'day_number' => 1, 'event_date' => now('Asia/Manila')->toDateString(), 'status' => 'OPEN']);
        for ($i = 0; $i < 4; $i++) {
            $participant = Participant::create(['event_id' => $event->id, 'participant_code' => 'SPIN'.$i]);
            $evaluation = Evaluation::create(['participant_id' => $participant->id]);
            GameSession::create(['participant_id' => $participant->id, 'evaluation_id' => $evaluation->id, 'prize_code' => 'SPIN-CODE-'.$i]);
            $this->withHeaders($this->participantSessionHeaders($participant))->postJson('/api/spin', ['code' => 'SPIN-CODE-'.$i])->assertStatus($i < 3 ? 200 : 409);
            if ($i < 3) $this->postJson('/api/spin', ['code' => 'SPIN-CODE-'.$i])->assertOk()->assertJsonPath('already_spun', true);
        }
        $this->assertSame(0, Prize::find($id)->current_inventory);
        $this->assertSame(3, GameSession::where('wheel_spun', true)->count());
    }

    public function test_reset_authentication_confirmation_and_empty_state(): void
    {
        $admin = $this->admin();
        $event = $this->event();
        Booth::create(['event_id' => $event->id, 'booth_name' => 'Reset Booth']);
        Prize::create(['event_id' => $event->id, 'name' => 'Reset Prize']);
        $participant = Participant::create(['event_id' => $event->id, 'participant_code' => 'RESET001']);
        $this->participantSessionHeaders($participant);
        $this->postJson('/api/admin/system-reset', ['password' => 'wrong', 'confirmation' => 'RESET EVERYTHING'])->assertUnprocessable();
        $this->postJson('/api/admin/system-reset', ['password' => 'reset-secret', 'confirmation' => 'RESET'])->assertUnprocessable();
        $this->assertDatabaseCount('booths', 1);
        $this->postJson('/api/admin/system-reset', ['password' => 'reset-secret', 'confirmation' => 'RESET EVERYTHING'])->assertOk();
        foreach (['events', 'booths', 'prizes', 'participants', 'participant_sessions', 'activity_logs'] as $table) $this->assertDatabaseCount($table, 0);
        $this->assertDatabaseHas('users', ['id' => $admin->id]);
        $snapshot = app(\App\Services\EventSetupSnapshot::class);
        $this->assertFalse($snapshot->restore($snapshot->directory(), true));
        $this->assertDatabaseCount('events', 0);
        $this->postJson('/api/participants/register')->assertStatus(503);
        $this->putJson('/api/admin/events/settings', ['name' => 'Next Event'])->assertOk();
        $this->getJson('/api/event/settings')->assertJsonPath('setup_locked', false);
    }

    public function test_reset_rolls_back_all_deletions_if_any_table_fails(): void
    {
        $this->admin();
        $event = $this->event();
        Booth::create(['event_id' => $event->id, 'booth_name' => 'Keep on failure']);
        DB::unprepared("CREATE TRIGGER prevent_reset BEFORE DELETE ON events BEGIN SELECT RAISE(ABORT, 'reset failure'); END");
        $this->postJson('/api/admin/system-reset', ['password' => 'reset-secret', 'confirmation' => 'RESET EVERYTHING'])->assertStatus(500);
        $this->assertDatabaseCount('booths', 1);
        $this->assertDatabaseCount('events', 1);
        $this->assertDatabaseCount('system_state', 0);
    }

    public function test_non_admin_cannot_reset_or_edit(): void
    {
        Sanctum::actingAs(User::factory()->create(['is_admin' => false]));
        $this->postJson('/api/admin/system-reset')->assertForbidden();
        $this->postJson('/api/admin/prizes')->assertForbidden();
    }

    public function test_statistics_include_zero_visits_and_filter_days(): void
    {
        $stats = app(DashboardStatistics::class);
        $this->assertSame(['count' => 0, 'mean' => null, 'median' => null, 'modes' => []], $stats->summarize([]));
        $this->assertSame(['count' => 4, 'mean' => 2.5, 'median' => 2.5, 'modes' => [1.0, 4.0]], $stats->summarize([4, 1, 4, 1]));
        $this->admin();
        $event = $this->event();
        $question = EvaluationQuestion::create(['event_id' => $event->id, 'question' => 'Overall experience', 'type' => 'rating']);
        foreach ([1, 5] as $i => $rating) {
            $day = EventDay::create(['event_id' => $event->id, 'day_number' => $i+1, 'event_date' => now()->addDays($i)->toDateString(), 'status' => 'OPEN']);
            $participant = Participant::create(['event_id' => $event->id, 'registered_event_day_id' => $day->id, 'participant_code' => 'STATS'.$i]);
            $evaluation = Evaluation::create(['participant_id' => $participant->id]);
            EvaluationAnswer::create(['evaluation_id' => $evaluation->id, 'evaluation_question_id' => $question->id, 'answer' => (string) $rating]);
        }
        $this->getJson('/api/admin/dashboard?event_id='.$event->id)->assertOk()->assertJsonPath('central_tendency.booth_visits.count', 2)->assertJsonPath('central_tendency.booth_visits.mean', 0)->assertJsonPath('central_tendency.evaluation_ratings.0.mean', 3);
        $this->getJson('/api/admin/dashboard?event_id='.$event->id.'&event_day_id='.$day->id)->assertOk()->assertJsonPath('central_tendency.booth_visits.count', 1)->assertJsonPath('central_tendency.evaluation_ratings.0.mean', 5);
    }
}
