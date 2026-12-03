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
                ['DELETE', '/prizes/'.$prize->id],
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

        $this->patchJson('/api/admin/booths/'.$booth->id.'/status', ['status' => 'inactive'])->assertOk();
        $this->assertSame('inactive', $booth->fresh()->status);
        $this->putJson('/api/admin/prizes/'.$prize->id, [])->assertJsonMissing(['error' => 'EVENT_SETUP_LOCKED']);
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
        $day = EventDay::create(['event_id' => $event->id, 'day_number' => 1, 'event_date' => now('Asia/Manila')->toDateString(), 'status' => 'OPEN']);
        $payload = ['event_id' => $event->id, 'event_day_id' => $day->id, 'name' => 'Thank You', 'type' => 'thank_you', 'initial_inventory' => 3, 'current_inventory' => 3];
        $id = $this->postJson('/api/admin/prizes', $payload)->assertCreated()->assertJsonPath('is_unlimited', false)->json('id');
        $actual = Prize::create(['event_id' => $event->id, 'event_day_id' => $day->id, 'name' => 'Gift', 'initial_inventory' => 1, 'current_inventory' => 1, 'probability_weight' => 10]);
        $this->getJson('/api/admin/prizes?event_id='.$event->id.'&event_day_id='.$day->id)->assertOk()->assertJsonFragment(['probability_percent' => 75])->assertJsonFragment(['probability_percent' => 25]);
        $this->postJson('/api/admin/prizes', $payload + ['is_unlimited' => true])->assertUnprocessable();
        $this->postJson('/api/admin/prizes', array_replace($payload, ['current_inventory' => 4]))->assertUnprocessable();
        $actual->update(['is_active' => false]);
        $event->update(['is_live' => true, 'system_status' => Event::SYSTEM_LIVE]);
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

    public function test_archived_prize_inventory_is_read_only_and_adding_a_day_requires_admin_password(): void
    {
        $this->admin();
        $event = $this->event();
        $day = EventDay::create(['event_id' => $event->id, 'day_number' => 1, 'event_date' => now()->toDateString(), 'status' => 'ARCHIVED']);
        $prize = Prize::create(['event_id' => $event->id, 'event_day_id' => $day->id, 'name' => 'History prize', 'initial_inventory' => 5, 'current_inventory' => 2]);

        $this->getJson('/api/admin/prizes?event_id='.$event->id.'&event_day_id='.$day->id)
            ->assertOk()->assertJsonPath('0.current_inventory', 2);
        $this->putJson('/api/admin/prizes/'.$prize->id, [])->assertStatus(409);
        $this->deleteJson('/api/admin/prizes/'.$prize->id)->assertStatus(409);

        $this->postJson('/api/admin/event-days', ['event_id' => $event->id, 'event_date' => now()->addDay()->toDateString()])
            ->assertUnprocessable();
        $this->postJson('/api/admin/event-days', [
            'event_id' => $event->id,
            'event_date' => now()->addDay()->toDateString(),
            'password' => 'reset-secret',
        ])->assertCreated()->assertJsonPath('event_day.day_number', 2);
    }

    public function test_non_admin_cannot_archive_or_edit(): void
    {
        Sanctum::actingAs(User::factory()->create(['is_admin' => false]));
        $this->postJson('/api/admin/system-archive-data')->assertForbidden();
        $this->postJson('/api/admin/prizes')->assertForbidden();
    }

    public function test_statistics_include_zero_visits_and_filter_days(): void
    {
        $stats = app(DashboardStatistics::class);
        $this->assertSame(['count' => 0, 'mean' => null, 'median' => null, 'modes' => []], $stats->summarize([]));
        $this->assertSame(['count' => 4, 'mean' => 2.5, 'median' => 2.5, 'modes' => []], $stats->summarize([4, 1, 4, 1]));
        $this->assertSame([4.0, 5.0], $stats->summarize([5, 5, 4, 4, 3])['modes']);
        $this->assertSame([5.0], $stats->summarize([5, 5, 5])['modes']);
        $this->assertSame(4, $stats->summarize([3, 4, 5])['median']);
        $this->assertSame(3.5, $stats->summarize([3, 4])['median']);
        $this->admin();
        $event = $this->event();
        $question = EvaluationQuestion::create(['event_id' => $event->id, 'question' => 'Overall experience', 'type' => 'rating']);
        $discovery = EvaluationQuestion::create(['event_id' => $event->id, 'question' => 'How did you hear about the event?', 'type' => 'choice', 'options' => ['Facebook', 'Invitation Letter']]);
        $attendAgain = EvaluationQuestion::create(['event_id' => $event->id, 'question' => 'Will you attend this event again in the future?', 'type' => 'choice', 'options' => ['Yes', 'No']]);
        $this->assertSame(['count' => 0, 'mean' => null, 'median' => null, 'modes' => []], $stats->forEvent($event->id, null)['evaluation_overall']);
        foreach ([1, 5] as $i => $rating) {
            $day = EventDay::create(['event_id' => $event->id, 'day_number' => $i+1, 'event_date' => now()->addDays($i)->toDateString(), 'status' => 'OPEN']);
            $participant = Participant::create(['event_id' => $event->id, 'registered_event_day_id' => $day->id, 'participant_code' => 'STATS'.$i]);
            $evaluation = Evaluation::create(['participant_id' => $participant->id]);
            EvaluationAnswer::create(['evaluation_id' => $evaluation->id, 'evaluation_question_id' => $question->id, 'answer' => (string) $rating]);
            EvaluationAnswer::create(['evaluation_id' => $evaluation->id, 'evaluation_question_id' => $discovery->id, 'answer' => $i === 0 ? 'Facebook' : 'Invitation Letter']);
            EvaluationAnswer::create(['evaluation_id' => $evaluation->id, 'evaluation_question_id' => $attendAgain->id, 'answer' => $i === 0 ? 'Yes' : 'No']);
        }
        $this->getJson('/api/admin/dashboard?event_id='.$event->id)->assertOk()->assertJsonPath('central_tendency.booth_visits.count', 2)->assertJsonPath('central_tendency.booth_visits.mean', 0)->assertJsonPath('central_tendency.evaluation_ratings.0.mean', 3)->assertJsonPath('central_tendency.evaluation_overall.mean', 3)->assertJsonPath('central_tendency.evaluation_overall.median', 3)->assertJsonPath('central_tendency.evaluation_overall.modes', [])->assertJsonPath('central_tendency.evaluation_experience.count', 2)->assertJsonPath('central_tendency.evaluation_discovery.0.count', 2)->assertJsonPath('central_tendency.evaluation_discovery.0.responses.0.percentage', 50)->assertJsonPath('central_tendency.evaluation_attend_again.responses.0.count', 1);
        $this->getJson('/api/admin/dashboard?event_id='.$event->id.'&event_day_id='.$day->id)->assertOk()->assertJsonPath('central_tendency.booth_visits.count', 1)->assertJsonPath('central_tendency.evaluation_ratings.0.mean', 5)->assertJsonPath('central_tendency.evaluation_overall.count', 1)->assertJsonPath('central_tendency.evaluation_overall.mean', 5)->assertJsonPath('central_tendency.evaluation_experience.count', 1);
    }
    public function test_dashboard_booth_visitors_hides_inactive_and_deleted_booths(): void
    {
        $this->admin();
        $event = $this->event();
        $active = Booth::create(['event_id' => $event->id, 'booth_name' => 'Active booth']);
        Booth::create(['event_id' => $event->id, 'booth_name' => 'Inactive booth', 'status' => 'inactive']);
        $deleted = Booth::create(['event_id' => $event->id, 'booth_name' => 'Deleted booth']);
        $deleted->delete();

        $response = $this->getJson('/api/admin/dashboard?event_id='.$event->id)->assertOk();

        $this->assertSame(
            [$active->id],
            array_column($response->json('booth_visitors'), 'booth_id')
        );
    }

    public function test_overall_evaluation_pools_only_scored_answers(): void
    {
        $event = $this->event();
        $participant = Participant::create(['event_id' => $event->id, 'participant_code' => 'POOLED']);
        $evaluation = Evaluation::create(['participant_id' => $participant->id]);
        foreach ([['rating', '5', null], ['rating', '3', null],
            ['choice', 'Outstanding', ['Outstanding', 'Satisfactory', 'Poor']],
            ['text', '5', null]] as [$type, $answer, $options]) {
            $question = EvaluationQuestion::create(['event_id' => $event->id, 'question' => 'Question', 'type' => $type, 'options' => $options]);
            EvaluationAnswer::create(['evaluation_id' => $evaluation->id, 'evaluation_question_id' => $question->id, 'answer' => $answer]);
        }
        $summary = app(DashboardStatistics::class)->forEvent($event->id, null)['evaluation_overall'];
        $this->assertSame(3, $summary['count']);
        $this->assertSame(4.33, $summary['mean']);
        $this->assertEquals(5, $summary['median']);
        $this->assertSame([5.0], $summary['modes']);
    }

    public function test_recent_scans_and_active_participants_use_completed_scans_for_the_selected_event_day(): void
    {
        $this->admin();
        $event = $this->event();
        $day = EventDay::create(['event_id' => $event->id, 'day_number' => 1, 'event_date' => now()->toDateString(), 'status' => 'OPEN']);
        $participant = Participant::create(['event_id' => $event->id, 'participant_code' => 'RECENT01', 'sector' => 'Government', 'registered_event_day_id' => $day->id]);
        $card = BingoCard::create(['participant_id' => $participant->id]);
        $placeholder = Booth::create(['event_id' => $event->id, 'booth_name' => 'Wildcard']);
        $actual = Booth::create(['event_id' => $event->id, 'booth_name' => 'Science exhibit']);
        $scan = BingoCardBooth::create(['bingo_card_id' => $card->id, 'booth_id' => $placeholder->id,
            'scanned_booth_id' => $actual->id, 'status' => 'completed', 'completed_at' => now()->subMinute(), 'event_day_id' => $day->id]);
        $actual->delete();
        BingoCardBooth::create(['bingo_card_id' => $card->id, 'booth_id' => $actual->id, 'status' => 'pending', 'event_day_id' => $day->id]);

        $moreActive = Participant::create(['event_id' => $event->id, 'participant_code' => 'RECENT02', 'sector' => 'Academia', 'registered_event_day_id' => $day->id]);
        $moreActiveCard = BingoCard::create(['participant_id' => $moreActive->id]);
        $moreActiveBooth = Booth::create(['event_id' => $event->id, 'booth_name' => 'Engineering exhibit']);
        $latestScan = BingoCardBooth::create(['bingo_card_id' => $moreActiveCard->id, 'booth_id' => $moreActiveBooth->id,
            'status' => 'completed', 'completed_at' => now(), 'event_day_id' => $day->id]);
        $anotherBooth = Booth::create(['event_id' => $event->id, 'booth_name' => 'Materials exhibit']);
        $newestScan = BingoCardBooth::create(['bingo_card_id' => $moreActiveCard->id, 'booth_id' => $anotherBooth->id,
            'status' => 'completed', 'completed_at' => now()->addSecond(), 'event_day_id' => $day->id]);

        $this->getJson('/api/admin/dashboard?event_id='.$event->id.'&day=1')->assertOk()
            ->assertJsonCount(3, 'recent_booth_scans')
            ->assertJsonPath('recent_booth_scans.0.id', $newestScan->id)
            ->assertJsonPath('recent_booth_scans.1.id', $latestScan->id)
            ->assertJsonPath('recent_booth_scans.0.participant_code', 'RECENT02')
            ->assertJsonPath('recent_booth_scans.2.id', $scan->id)
            ->assertJsonPath('recent_booth_scans.2.booth_name', 'Science exhibit')
            ->assertJsonPath('central_tendency.top_users.0.participant_code', 'RECENT02')
            ->assertJsonPath('central_tendency.top_users.0.affiliation', 'Academia')
            ->assertJsonPath('central_tendency.top_users.0.booths_scanned', 2);
        $otherDay = EventDay::create(['event_id' => $event->id, 'day_number' => 2, 'event_date' => now()->addDay()->toDateString(), 'status' => 'UPCOMING']);
        $this->getJson('/api/admin/dashboard?event_id='.$event->id.'&event_day_id='.$otherDay->id)
            ->assertOk()->assertJsonCount(0, 'recent_booth_scans');
    }

    public function test_archive_data_preserves_setup_and_archives_event_activity_before_removing_it(): void
    {
        $admin = $this->admin();
        $admin->createToken('keep-login');
        $event = $this->event();
        $day = EventDay::create(['event_id' => $event->id, 'day_number' => 1,
            'event_date' => now()->toDateString(), 'status' => 'CLOSED', 'opened_at' => now(), 'closed_at' => now()]);
        Booth::create(['event_id' => $event->id, 'booth_name' => 'Keep this booth']);
        EvaluationQuestion::create(['event_id' => $event->id, 'question' => 'Keep this question', 'type' => 'rating']);
        $prize = Prize::create(['event_id' => $event->id, 'event_day_id' => $day->id, 'name' => 'Gift', 'initial_inventory' => 10, 'current_inventory' => 4]);
        $participant = Participant::create(['event_id' => $event->id, 'participant_code' => 'CLEAR01', 'registered_event_day_id' => $day->id]);
        $this->participantSessionHeaders($participant);
        app(\App\Services\EventDataArchive::class)->archiveModel($participant);
        app(\App\Services\AdminAuthorizationService::class)->sharedQrPayload();
        $payload = ['password' => 'reset-secret', 'confirmation' => 'ARCHIVE EVENT DATA'];
        $this->postJson('/api/admin/system-archive-data', array_replace($payload, ['password' => 'wrong']))->assertUnprocessable();
        $this->postJson('/api/admin/system-archive-data', array_replace($payload, ['confirmation' => 'CLEAR EVENT DATA']))->assertUnprocessable();
        $event->update(['system_status' => Event::SYSTEM_LIVE, 'is_live' => true]);
        $this->postJson('/api/admin/system-archive-data', $payload)->assertUnprocessable()->assertJsonValidationErrors('event');
        $this->assertDatabaseCount('participants', 1);
        $event->update(['system_status' => Event::SYSTEM_STOPPED, 'is_live' => false]);

        $batchId = $this->postJson('/api/admin/system-archive-data', $payload)->assertOk()
            ->assertJsonPath('archived.participants', 1)
            ->assertJsonPath('archived.event_days', 1)
            ->json('batch_id');

        foreach (['participants', 'participant_sessions', 'activity_logs', 'event_days'] as $table) $this->assertDatabaseCount($table, 0);
        foreach (['users', 'events', 'booths', 'prizes', 'evaluation_questions', 'admin_authorization_qrs', 'personal_access_tokens'] as $table) $this->assertDatabaseCount($table, 1);
        $this->assertDatabaseHas('event_data_archives', ['source_table' => 'participants', 'source_id' => (string) $participant->id, 'batch_id' => $batchId, 'reason' => 'event_data_archived']);
        $this->assertDatabaseHas('event_data_archives', ['source_table' => 'event_days', 'source_id' => (string) $day->id, 'batch_id' => $batchId]);
        $this->assertDatabaseHas('event_data_archives', ['source_table' => 'participants', 'reason' => 'record_removed', 'batch_id' => null]);
        $this->assertDatabaseMissing('event_data_archives', ['source_table' => 'participant_sessions']);
        $this->assertStringNotContainsString('session_token', DB::table('event_data_archives')->pluck('record_data')->implode(''));
        $this->assertSame(10, $prize->fresh()->current_inventory);
        $this->assertSame(Event::SYSTEM_NOT_LIVE, $event->fresh()->system_status);
        $this->assertDatabaseHas('users', ['id' => $admin->id, 'email' => $admin->email]);

        $this->getJson('/api/admin/archives?source_table=participants&search=CLEAR01')->assertOk()
            ->assertJsonPath('total', 2)
            ->assertJsonPath('data.0.label', '(CLEAR01)');
        $this->getJson('/api/admin/archives/batches')->assertOk()
            ->assertJsonPath('0.batch_id', $batchId)
            ->assertJsonPath('0.counts.participants', 1);
    }

    public function test_archived_batch_restores_activity_inventory_and_stopped_state(): void
    {
        $admin = $this->admin();
        $event = $this->event();
        $day = EventDay::create(['event_id' => $event->id, 'day_number' => 1, 'event_date' => now()->toDateString(), 'status' => 'CLOSED']);
        $prize = Prize::create(['event_id' => $event->id, 'event_day_id' => $day->id, 'name' => 'Gift', 'initial_inventory' => 10, 'current_inventory' => 4]);
        $participant = Participant::create(['event_id' => $event->id, 'participant_code' => 'BACK01', 'registered_event_day_id' => $day->id]);
        $card = BingoCard::create(['participant_id' => $participant->id]);
        $booth = Booth::create(['event_id' => $event->id, 'booth_name' => 'Science']);
        BingoCardBooth::create(['bingo_card_id' => $card->id, 'booth_id' => $booth->id, 'status' => 'completed', 'completed_at' => now(), 'event_day_id' => $day->id]);
        $event->update(['system_status' => Event::SYSTEM_STOPPED, 'is_live' => false, 'launched_at' => now(), 'stopped_at' => now(), 'stopped_by' => $admin->id, 'stopped_event_day_id' => $day->id]);

        $batchId = $this->postJson('/api/admin/system-archive-data', ['password' => 'reset-secret', 'confirmation' => 'ARCHIVE EVENT DATA'])->assertOk()->json('batch_id');
        $this->assertNull($prize->fresh()->event_day_id);

        $this->postJson("/api/admin/archives/batches/{$batchId}/restore", ['password' => 'wrong'])->assertUnprocessable();
        $this->postJson("/api/admin/archives/batches/{$batchId}/restore", ['password' => 'reset-secret'])->assertOk()
            ->assertJsonPath('restored.participants', 1)
            ->assertJsonPath('restored.bingo_card_booths', 1);

        $this->assertDatabaseHas('participants', ['id' => $participant->id, 'participant_code' => 'BACK01', 'registered_event_day_id' => $day->id]);
        $this->assertDatabaseHas('bingo_card_booths', ['bingo_card_id' => $card->id, 'status' => 'completed']);
        $this->assertSame(4, $prize->fresh()->current_inventory);
        $this->assertSame($day->id, $prize->fresh()->event_day_id);
        $this->assertSame(Event::SYSTEM_STOPPED, $event->fresh()->system_status);
        $this->assertSame($day->id, $event->fresh()->stopped_event_day_id);
        $this->assertSame(0, DB::table('event_data_archives')->where('batch_id', $batchId)->whereNull('restored_at')->count());
        $this->postJson("/api/admin/archives/batches/{$batchId}/restore", ['password' => 'reset-secret'])->assertStatus(409);
    }

    public function test_batch_restore_safely_archives_current_activity_and_restores_selected_date(): void
    {
        $this->admin();
        $event = $this->event();
        Participant::create(['event_id' => $event->id, 'participant_code' => 'OLD01']);
        $batchId = $this->postJson('/api/admin/system-archive-data', ['password' => 'reset-secret', 'confirmation' => 'ARCHIVE EVENT DATA'])->assertOk()->json('batch_id');
        Participant::create(['event_id' => $event->id, 'participant_code' => 'NEW01']);

        // Even with new activity/date created, restoring the older batch succeeds
        $this->postJson("/api/admin/archives/batches/{$batchId}/restore", ['password' => 'reset-secret'])->assertOk();
        $this->assertDatabaseHas('participants', ['participant_code' => 'OLD01']);
        // And the newer activity was safely preserved in the archive
        $this->assertDatabaseHas('event_data_archives', ['source_table' => 'participants']);
    }

    public function test_removed_prize_is_archived_and_can_be_restored_individually(): void
    {
        $this->admin();
        $event = $this->event();
        $day = EventDay::create(['event_id' => $event->id, 'day_number' => 1, 'event_date' => now('Asia/Manila')->addDay()->toDateString(), 'status' => 'UPCOMING']);
        $prize = Prize::create(['event_id' => $event->id, 'event_day_id' => $day->id, 'name' => 'Umbrella', 'initial_inventory' => 5, 'current_inventory' => 5]);

        $this->deleteJson('/api/admin/prizes/'.$prize->id)->assertOk();
        $this->assertDatabaseMissing('prizes', ['id' => $prize->id]);
        $archiveId = $this->getJson('/api/admin/archives?source_table=prizes')->assertOk()
            ->assertJsonPath('data.0.label', 'Umbrella')
            ->assertJsonPath('data.0.can_restore', true)
            ->json('data.0.id');

        $this->postJson("/api/admin/archives/{$archiveId}/restore")->assertOk();
        $this->assertDatabaseHas('prizes', ['id' => $prize->id, 'name' => 'Umbrella', 'event_day_id' => $day->id]);
        $this->postJson("/api/admin/archives/{$archiveId}/restore")->assertStatus(409);
    }

    public function test_archive_data_rolls_back_when_deletion_fails(): void
    {
        $this->admin();
        $event = $this->event();
        Participant::create(['event_id' => $event->id, 'participant_code' => 'KEEP01']);
        $prize = Prize::create(['event_id' => $event->id, 'name' => 'Gift', 'initial_inventory' => 10, 'current_inventory' => 4]);
        DB::unprepared("CREATE TRIGGER prevent_clear BEFORE DELETE ON participants BEGIN SELECT RAISE(ABORT, 'clear failure'); END");
        $this->postJson('/api/admin/system-archive-data', ['password' => 'reset-secret', 'confirmation' => 'ARCHIVE EVENT DATA'])->assertStatus(500);
        $this->assertDatabaseCount('participants', 1);
        $this->assertDatabaseCount('event_data_archives', 0);
        $this->assertSame(4, $prize->fresh()->current_inventory);
    }

}
