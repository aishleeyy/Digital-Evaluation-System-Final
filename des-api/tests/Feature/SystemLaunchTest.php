<?php

namespace Tests\Feature;

use App\Models\Booth;
use App\Models\EvaluationQuestion;
use App\Models\Event;
use App\Models\EventDay;
use App\Models\Prize;
use App\Models\SystemLaunchAudit;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SystemLaunchTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_validation_checks_configuration_but_launch_creates_the_event_day(): void
    {
        $admin = $this->makeAdmin();
        $event = Event::create([
            'name' => 'Launch Validation Event',
            'venue' => 'Test Venue',
            'start_date' => '2026-08-28',
            'end_date' => '2026-08-30',
            'status' => 'active',
            'total_required_booths' => 1,
        ]);

        Sanctum::actingAs($admin);

        $response = $this->postJson('/api/admin/system-launch/validate')
            ->assertStatus(422)
            ->assertJsonPath('ready', false)
            ->assertJsonFragment(['code' => 'booths_missing'])
            ->assertJsonFragment(['code' => 'evaluation_questions_missing'])
            // Nothing to copy, so today's Event Day would start empty; prizes can be added while LIVE.
            ->assertJsonPath('new_day.default_choice', 'empty')
            ->assertJsonPath('new_day.copy_source', null);

        $codes = collect($response->json('issues'))->pluck('code');
        $this->assertNotContains('event_days_missing', $codes);
        $this->assertFalse((bool) $event->fresh()->is_live);
    }

    public function test_wrong_password_does_not_create_or_launch_anything(): void
    {
        $this->setManilaNow('2026-08-29 10:00:00');
        $admin = $this->makeAdmin();
        $event = $this->makeConfiguredEvent();
        Sanctum::actingAs($admin);

        $this->postJson('/api/admin/system-launch', [
            'password' => 'wrong-password',
        ])
            ->assertStatus(422)
            ->assertJsonPath(
                'errors.password.0',
                'The admin password is incorrect.'
            );

        $this->assertDatabaseCount('event_days', 0);
        $this->assertSame(Event::SYSTEM_NOT_LIVE, $event->fresh()->system_status);
    }

    public function test_launch_creates_today_and_repeated_launch_is_idempotent(): void
    {
        $this->setManilaNow('2026-08-29 10:00:00');
        $admin = $this->makeAdmin();
        $event = $this->makeConfiguredEvent();
        Sanctum::actingAs($admin);

        $first = $this->launch()
            ->assertOk()
            ->assertJsonPath('message', 'SYSTEM IS NOW LIVE')
            ->assertJsonPath('status.status', Event::SYSTEM_LIVE)
            ->assertJsonPath('opened_event_day.event_date', '2026-08-29')
            ->assertJsonPath('opened_event_day.status', EventDay::STATUS_OPEN);

        $dayId = $first->json('opened_event_day.id');

        $this->launch()
            ->assertOk()
            ->assertJsonPath('opened_event_day.id', $dayId)
            ->assertJsonPath('detail', "Today's Event Day is already open.");

        $this->assertDatabaseCount('event_days', 1);
        $this->assertDatabaseHas('event_days', [
            'id' => $dayId,
            'event_id' => $event->id,
            'event_date' => '2026-08-29',
            'status' => EventDay::STATUS_OPEN,
        ]);
        $this->assertDatabaseCount('system_launch_audits', 1);
        $this->assertDatabaseHas('system_launch_audits', [
            'event_id' => $event->id,
            'admin_id' => $admin->id,
            'action' => SystemLaunchAudit::ACTION_LAUNCH,
        ]);
    }

    public function test_database_rejects_duplicate_event_dates(): void
    {
        $event = $this->makeConfiguredEvent();

        EventDay::create([
            'event_id' => $event->id,
            'day_number' => 1,
            'event_date' => '2026-08-29',
            'status' => EventDay::STATUS_ARCHIVED,
        ]);

        $this->expectException(QueryException::class);

        EventDay::create([
            'event_id' => $event->id,
            'day_number' => 2,
            'event_date' => '2026-08-29',
            'status' => EventDay::STATUS_OPEN,
        ]);
    }

    public function test_stop_archives_today_and_launch_reopens_the_same_row(): void
    {
        $this->setManilaNow('2026-08-29 10:00:00');
        $admin = $this->makeAdmin();
        $event = $this->makeConfiguredEvent();
        Sanctum::actingAs($admin);

        $dayId = $this->launch()->json('opened_event_day.id');

        $this->postJson('/api/admin/system-launch/stop', [
            'password' => 'secret-password',
        ])
            ->assertOk()
            ->assertJsonPath('status.status', Event::SYSTEM_STOPPED)
            ->assertJsonPath('archived_event_days.0.id', $dayId)
            ->assertJsonPath(
                'archived_event_days.0.status',
                EventDay::STATUS_ARCHIVED
            );

        $archivedDay = EventDay::findOrFail($dayId);
        $this->assertNotNull($archivedDay->closed_at);
        $this->assertNotNull($archivedDay->archived_at);
        $this->assertNotNull($archivedDay->archive_batch_id);

        $this->postJson('/api/scan/verify', [
            'qr_code' => 'LAUNCH-TEST-BOOTH-' . $event->id,
        ])
            ->assertForbidden()
            ->assertJsonPath('error', 'SYSTEM_STOPPED');

        $this->launch()
            ->assertOk()
            ->assertJsonPath('opened_event_day.id', $dayId)
            ->assertJsonPath('opened_event_day.status', EventDay::STATUS_OPEN)
            ->assertJsonPath('detail', "Today's archived Event Day was reopened.");

        $reopened = EventDay::findOrFail($dayId);
        $this->assertNull($reopened->closed_at);
        $this->assertNull($reopened->archived_at);
        $this->assertDatabaseCount('event_days', 1);
        $this->assertDatabaseHas('system_launch_audits', [
            'event_day_id' => $dayId,
            'action' => SystemLaunchAudit::ACTION_REOPEN,
        ]);

        $this->postJson('/api/scan/verify', [
            'qr_code' => 'LAUNCH-TEST-BOOTH-' . $event->id,
        ])
            ->assertOk()
            ->assertJsonPath('valid', true);
    }

    public function test_archived_row_can_be_reopened_with_password(): void
    {
        $admin = $this->makeAdmin();
        $event = $this->makeConfiguredEvent();
        $event->update([
            'system_status' => Event::SYSTEM_STOPPED,
            'is_live' => false,
        ]);
        $day = $this->makeDay($event, '2026-08-28', EventDay::STATUS_ARCHIVED);
        Sanctum::actingAs($admin);

        $this->postJson("/api/admin/event-days/{$day->id}/reopen", [
            'password' => 'secret-password',
        ])
            ->assertOk()
            ->assertJsonPath('event_day.id', $day->id)
            ->assertJsonPath('event_day.status', EventDay::STATUS_OPEN)
            ->assertJsonPath('status.status', Event::SYSTEM_LIVE);

        $this->assertNull($day->fresh()->closed_at);
        $this->assertNull($day->fresh()->archived_at);
        $this->assertDatabaseCount('event_days', 1);
    }

    public function test_reopen_is_rejected_when_another_day_is_open(): void
    {
        $admin = $this->makeAdmin();
        $event = $this->makeConfiguredEvent();
        $archived = $this->makeDay(
            $event,
            '2026-08-28',
            EventDay::STATUS_ARCHIVED,
            1
        );
        $open = $this->makeDay(
            $event,
            '2026-08-29',
            EventDay::STATUS_OPEN,
            2
        );
        Sanctum::actingAs($admin);

        $this->postJson("/api/admin/event-days/{$archived->id}/reopen", [
            'password' => 'secret-password',
        ])
            ->assertStatus(422)
            ->assertJsonPath(
                'errors.event_day.0',
                "Day {$open->day_number} is already OPEN. Stop it before reopening another day."
            );

        $this->assertSame(EventDay::STATUS_ARCHIVED, $archived->fresh()->status);
        $this->assertSame(EventDay::STATUS_OPEN, $open->fresh()->status);
    }

    public function test_only_archived_unlinked_rows_can_be_deleted(): void
    {
        $admin = $this->makeAdmin();
        $event = $this->makeConfiguredEvent();
        $archived = $this->makeDay(
            $event,
            '2026-08-28',
            EventDay::STATUS_ARCHIVED,
            1
        );
        $open = $this->makeDay(
            $event,
            '2026-08-29',
            EventDay::STATUS_OPEN,
            2
        );
        Sanctum::actingAs($admin);

        $this->deleteJson("/api/admin/event-days/{$open->id}")
            ->assertStatus(409)
            ->assertJsonPath('message', 'Only an archived Event Day can be deleted.');

        $this->deleteJson("/api/admin/event-days/{$archived->id}")
            ->assertOk();

        $this->assertDatabaseMissing('event_days', ['id' => $archived->id]);
        $this->assertDatabaseHas('event_data_archives', [
            'source_table' => 'event_days',
            'source_id' => (string) $archived->id,
            'reason' => 'event_day_removed',
        ]);
        $this->assertDatabaseHas('event_days', [
            'id' => $open->id,
            'status' => EventDay::STATUS_OPEN,
        ]);
    }

    public function test_manila_date_is_correct_just_after_philippine_midnight(): void
    {
        Carbon::setTestNow(
            Carbon::parse('2026-08-28 16:05:00', 'UTC')
        );
        $admin = $this->makeAdmin();
        $event = $this->makeConfiguredEvent();
        Sanctum::actingAs($admin);

        $this->launch()
            ->assertOk()
            ->assertJsonPath('opened_event_day.event_date', '2026-08-29');

        $this->assertDatabaseHas('event_days', [
            'event_id' => $event->id,
            'event_date' => '2026-08-29',
        ]);
        $this->assertDatabaseMissing('event_days', [
            'event_id' => $event->id,
            'event_date' => '2026-08-28',
        ]);
    }

    private function launch()
    {
        return $this->postJson('/api/admin/system-launch', [
            'password' => 'secret-password',
        ]);
    }

    private function setManilaNow(string $dateTime): void
    {
        Carbon::setTestNow(Carbon::parse($dateTime, 'Asia/Manila'));
    }

    private function makeAdmin(): User
    {
        return User::factory()->create([
            'password' => 'secret-password',
            'is_admin' => true,
        ]);
    }

    private function makeConfiguredEvent(): Event
    {
        $event = Event::create([
            'name' => 'Configured Launch Event',
            'venue' => 'Central Luzon Exhibit Center',
            'start_date' => '2026-08-20',
            'end_date' => '2026-08-30',
            'status' => 'active',
            'total_required_booths' => 1,
            'minimum_required_booth_visits' => 1,
            'booth_requirement_mode' => Event::MODE_FIXED_QUOTAS,
            'centerpiece_always_included' => true,
            'quota_centerpiece' => 1,
            'quota_big_four' => 0,
            'quota_confirmed' => 0,
            'quota_wildcard' => 0,
        ]);

        Booth::create([
            'event_id' => $event->id,
            'booth_name' => 'Teki Interactive Centerpiece',
            'booth_number' => 'C-01',
            'zone' => 'Centerpiece',
            'category' => Booth::CATEGORY_CENTERPIECE,
            'status' => 'active',
            'qr_code' => 'LAUNCH-TEST-BOOTH-' . $event->id,
        ]);

        Prize::create([
            'event_id' => $event->id,
            'name' => 'Launch Test Prize',
            'type' => Prize::TYPE_ACTUAL,
            'initial_inventory' => 10,
            'current_inventory' => 10,
            'is_unlimited' => false,
            'probability_weight' => 10,
            'is_active' => true,
        ]);

        EvaluationQuestion::create([
            'event_id' => $event->id,
            'question' => 'How was the event?',
            'type' => 'rating',
            'required' => true,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        return $event;
    }

    private function makeDay(
        Event $event,
        string $date,
        string $status,
        int $number = 1
    ): EventDay {
        $timestamp = Carbon::parse($date . ' 09:00:00', 'Asia/Manila');

        return EventDay::create([
            'event_id' => $event->id,
            'day_number' => $number,
            'event_date' => $date,
            'status' => $status,
            'opened_at' => $timestamp,
            'closed_at' => $status === EventDay::STATUS_ARCHIVED
                ? $timestamp->copy()->addHour()
                : null,
            'archived_at' => $status === EventDay::STATUS_ARCHIVED
                ? $timestamp->copy()->addHour()
                : null,
        ]);
    }
}
