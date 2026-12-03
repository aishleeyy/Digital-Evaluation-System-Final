<?php

namespace Tests\Feature;

use App\Models\{Evaluation, Event, EventDay, GameSession, Participant, Prize};
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/** Separate PHP processes against a real SQLite file: no in-memory transaction simulation. */
class ConcurrentWeightedSpinTest extends TestCase
{
    private string $database;
    private array $files = [];
    private array $workers = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->database = tempnam(sys_get_temp_dir(), 'rstw-spin-');
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => $this->database]);
        DB::purge('sqlite');
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
    }

    protected function tearDown(): void
    {
        foreach ($this->workers as $worker) if ($worker->isRunning()) $worker->stop();
        DB::disconnect('sqlite');
        foreach (array_merge($this->files, [$this->database, $this->database.'-wal', $this->database.'-shm']) as $file) {
            if (is_file($file)) unlink($file);
        }
        parent::tearDown();
    }

    private function pool(int $quantity): array
    {
        $event = Event::create(['name' => 'Concurrent spin', 'status' => 'active',
            'start_date' => now()->toDateString(), 'end_date' => now()->toDateString(),
            'is_live' => true, 'system_status' => Event::SYSTEM_LIVE]);
        $day = EventDay::create(['event_id' => $event->id, 'day_number' => 1,
            'event_date' => now('Asia/Manila')->toDateString(), 'status' => 'OPEN']);
        $prize = Prize::create(['event_id' => $event->id, 'event_day_id' => $day->id,
            'name' => 'Last bookmark', 'type' => 'actual', 'value_tier' => 'Consolation',
            'initial_inventory' => $quantity, 'current_inventory' => $quantity, 'probability_weight' => 8, 'is_active' => true]);
        return [$event, $prize];
    }

    private function makeSpinSession(Event $event, string $code): array
    {
        $participant = Participant::create(['event_id' => $event->id, 'participant_code' => $code]);
        $evaluation = Evaluation::create(['participant_id' => $participant->id]);
        $session = GameSession::create(['participant_id' => $participant->id,
            'evaluation_id' => $evaluation->id, 'prize_code' => $code]);
        return [$session->prize_code, $this->participantSessionHeaders($participant)['X-Participant-Session']];
    }

    private function overlap(array $requests): array
    {
        $barrier = $this->database.'.go';
        $this->files[] = $barrier;
        foreach ($requests as $index => [$code, $token]) {
            $marker = $this->database.'.'.$index;
            $this->files[] = $marker.'.ready';
            $worker = new Process([PHP_BINARY, base_path('tests/Fixtures/concurrent-spin.php'), $code, $token, $marker, $barrier], base_path(), [
                'APP_ENV' => 'testing', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $this->database,
                'DB_URL' => '', 'DB_TRANSACTION_MODE' => 'IMMEDIATE', 'CACHE_STORE' => 'array',
                'APP_CONFIG_CACHE' => $this->database.'.config', 'APP_ROUTES_CACHE' => $this->database.'.routes',
            ]);
            $worker->setTimeout(30);
            $worker->start();
            $this->workers[] = $worker;
        }
        $deadline = microtime(true) + 15;
        do {
            $ready = count(array_filter($this->files, fn ($file) => str_ends_with($file, '.ready') && is_file($file)));
            if ($ready === count($requests)) break;
            if (microtime(true) > $deadline) $this->fail('Workers did not reach the spin barrier: '.implode(' ', array_map(fn ($p) => $p->getErrorOutput(), $this->workers)));
            usleep(10000);
        } while (true);
        touch($barrier);
        $responses = [];
        foreach ($this->workers as $worker) {
            $worker->wait();
            $this->assertTrue($worker->isSuccessful(), $worker->getErrorOutput());
            $response = json_decode($worker->getOutput(), true);
            $this->assertIsArray($response, $worker->getOutput());
            $responses[] = $response;
        }
        return $responses;
    }

    public function test_simultaneous_participants_cannot_oversell_the_last_unit(): void
    {
        [$event, $prize] = $this->pool(1);
        $responses = $this->overlap([$this->makeSpinSession($event, 'RACE1'), $this->makeSpinSession($event, 'RACE2'), $this->makeSpinSession($event, 'RACE3')]);
        $statuses = array_column($responses, 'status');
        sort($statuses);
        $this->assertSame([200, 409, 409], $statuses, json_encode($responses));
        $this->assertSame(0, $prize->fresh()->current_inventory);
        $this->assertDatabaseCount('prize_draws', 1);
        $this->assertDatabaseCount('prize_releases', 1);
        $this->assertSame(1, GameSession::where('wheel_spun', true)->count());
    }

    public function test_simultaneous_duplicate_requests_deduct_once_and_keep_one_draw(): void
    {
        [$event, $prize] = $this->pool(3);
        $request = $this->makeSpinSession($event, 'DUPLICATE');
        $responses = $this->overlap([$request, $request, $request]);
        $this->assertSame([200, 200, 200], array_column($responses, 'status'), json_encode($responses));
        $this->assertSame(1, count(array_filter($responses, fn ($r) => !$r['body']['already_spun'])));
        $this->assertSame(2, $prize->fresh()->current_inventory);
        $this->assertDatabaseCount('prize_draws', 1);
        $this->assertDatabaseCount('prize_releases', 1);
    }
}
