<?php
namespace Tests\Feature;

use App\Services\EventSetupSnapshot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class EventSetupSnapshotTest extends TestCase
{
    use RefreshDatabase;
    private string $temporary;
    private string $originalPublic;
    private string $originalStorage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->temporary = sys_get_temp_dir().'/rstw-snapshot-'.bin2hex(random_bytes(6));
        $this->originalPublic = public_path();
        $this->originalStorage = storage_path();
        File::ensureDirectoryExists($this->temporary.'/storage/framework/cache');
        File::ensureDirectoryExists($this->temporary.'/storage/logs');
        $this->app->useStoragePath($this->temporary.'/storage');
        File::ensureDirectoryExists($this->temporary.'/public');
        $this->app->usePublicPath($this->temporary.'/public');
    }
    protected function tearDown(): void
    {
        $this->app->usePublicPath($this->originalPublic);
        $this->app->useStoragePath($this->originalStorage);
        File::deleteDirectory($this->temporary);
        parent::tearDown();
    }
    public function test_all_bundled_configuration_and_images_restore_without_people(): void
    {
        $service = app(EventSetupSnapshot::class);
        $bundle = json_decode(File::get($service->directory().'/snapshot.json'), true);
        $this->assertTrue($service->restore($service->directory()));
        foreach ($bundle['tables'] as $table => $rows) {
            $this->assertSame(count($rows), DB::table($table)->count(), $table);
            foreach ($rows as $row) {
                $actual = (array) DB::table($table)->where('id', $row['id'])->first();
                foreach ($row as $key => $value) $this->assertEquals($table === 'prizes' && $key === 'is_unlimited' ? false : $value, $actual[$key], $table.'.'.$key);
            }
        }
        foreach ($bundle['assets'] as $asset) $this->assertSame($asset['sha256'], hash_file('sha256', public_path($asset['target'])));
        foreach (['users', 'participants', 'evaluations', 'personal_access_tokens', 'participant_sessions', 'admin_authorization_qrs'] as $table) {
            $this->assertSame(0, DB::table($table)->count());
        }
        $this->assertFalse($service->restore($service->directory(), true));
        $this->assertSame(count($bundle['tables']['booths']), DB::table('booths')->count());
    }
    public function test_existing_records_and_changed_images_are_preserved(): void
    {
        $service = app(EventSetupSnapshot::class);
        $service->restore($service->directory());
        $id = DB::table('booths')->value('id');
        DB::table('booths')->where('id', $id)->update(['booth_number' => 'LOCAL-99']);
        $asset = json_decode(File::get($service->directory().'/snapshot.json'), true)['assets'][0];
        File::put(public_path($asset['target']), 'local replacement');
        $this->assertFalse($service->restore($service->directory(), true));
        $this->assertSame('LOCAL-99', DB::table('booths')->where('id', $id)->value('booth_number'));
        $this->assertSame('local replacement', File::get(public_path($asset['target'])));
        $this->expectException(\RuntimeException::class);
        $service->restore($service->directory());
    }
    public function test_corrupt_package_is_rejected_before_database_changes(): void
    {
        $service = app(EventSetupSnapshot::class);
        File::copyDirectory($service->directory(), $this->temporary.'/broken');
        $snapshot = json_decode(File::get($this->temporary.'/broken/snapshot.json'), true);
        File::put($this->temporary.'/broken/assets/'.$snapshot['assets'][0]['file'], 'corrupt');
        try {
            $service->restore($this->temporary.'/broken');
            $this->fail('Corrupt image accepted');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('checksum', $error->getMessage());
        }
        $this->assertSame(0, DB::table('events')->count());
    }
    public function test_export_omits_private_accounts_and_preserves_booth_numbers(): void
    {
        $service = app(EventSetupSnapshot::class);
        $service->restore($service->directory());
        DB::table('users')->insert(['name' => 'PRIVATE PERSON', 'email' => 'private@example.test', 'password' => 'PRIVATE_HASH', 'is_admin' => true]);
        $service->export($this->temporary.'/export');
        $text = File::get($this->temporary.'/export/snapshot.json');
        $this->assertStringNotContainsString('PRIVATE', $text);
        $this->assertStringNotContainsString('private@example.test', $text);
        $snapshot = json_decode($text, true);
        $this->assertSame(array_keys(EventSetupSnapshot::COLUMNS), array_keys($snapshot['tables']));
        $this->assertSame(DB::table('booths')->orderBy('id')->pluck('booth_number')->all(), array_column($snapshot['tables']['booths'], 'booth_number'));
    }
    public function test_fresh_install_creates_working_admin_and_reruns_preserve_credentials(): void
    {
        $this->artisan('event:restore-setup', ['--if-empty' => true])->assertSuccessful();
        $path = storage_path('app/setup-credentials.txt');
        $credentials = File::get($path);
        preg_match('/Password: (.+)/', $credentials, $match);
        $login = $this->postJson('/api/admin/login', ['email' => 'admin@dost.gov.ph', 'password' => $match[1]])->assertOk();
        $this->withToken($login->json('token'))->getJson('/api/admin/booths?event_id=1')->assertOk();
        $this->artisan('event:restore-setup', ['--if-empty' => true])->assertSuccessful();
        $this->assertSame($credentials, File::get($path));
        $this->assertSame(1, DB::table('users')->count());
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
        $this->assertSame($credentials, File::get($path));
        $this->assertSame(38, DB::table('booths')->count());
    }
}
