<?php
// Creates a NEW, isolated SQLite database; never overwrites an existing event database.
$options = getopt('', ['database:', 'catalog:']);
if (empty($options['database'])) {
    fwrite(STDERR, "Usage: php tools/load-test/prepare.php --database=/absolute/path/load-test.sqlite [--catalog=/path/booths.json]\n");
    exit(1);
}
$directory = realpath(dirname($options['database']));
if (!$directory) throw new RuntimeException('The database parent directory must already exist.');
$database = $directory.DIRECTORY_SEPARATOR.basename($options['database']);
if (file_exists($database)) throw new RuntimeException('Refusing to overwrite an existing database. Choose a new file.');
$catalog = $options['catalog'] ?? $database.'.booths.json';
if (file_exists($catalog)) throw new RuntimeException('Refusing to overwrite an existing catalog file.');
foreach (['APP_ENV' => 'testing', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $database, 'DB_URL' => '', 'APP_CONFIG_CACHE' => $database.'.config.php', 'APP_ROUTES_CACHE' => $database.'.routes.php'] as $key => $value) {
    putenv("$key=$value"); $_ENV[$key] = $value; $_SERVER[$key] = $value;
}
touch($database);
$base = dirname(__DIR__, 2).'/des-api';
require $base.'/vendor/autoload.php';
$app = require $base.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (config('database.connections.sqlite.database') !== $database) throw new RuntimeException('Database isolation check failed.');
if (Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]) !== 0) {
    throw new RuntimeException(Illuminate\Support\Facades\Artisan::output());
}
$event = App\Models\Event::create(['name' => 'RSTW 2026 Load Test', 'start_date' => now()->toDateString(), 'end_date' => now()->addDays(2)->toDateString(), 'status' => 'active', 'is_live' => true, 'system_status' => 'LIVE']);
App\Models\EventDay::create(['event_id' => $event->id, 'day_number' => 1, 'event_date' => now('Asia/Manila')->toDateString(), 'status' => 'OPEN']);
foreach (['centerpiece' => 2, 'big_four' => 6, 'confirmed' => 12, 'wildcard' => 4] as $category => $count) {
    for ($i = 1; $i <= $count; $i++) {
        App\Models\Booth::create(['event_id' => $event->id, 'booth_name' => "$category Booth $i", 'category' => $category, 'zone' => 'Zone 1', 'qr_code' => (string) Illuminate\Support\Str::uuid(), 'status' => 'active']);
    }
}
(new Database\Seeders\EvaluationQuestionSeeder)->run();
file_put_contents($catalog, $event->booths()->get(['id', 'zone', 'category', 'qr_code'])->toJson());
echo json_encode(['database' => $database, 'event_id' => $event->id, 'catalog' => $catalog], JSON_PRETTY_PRINT).PHP_EOL;
