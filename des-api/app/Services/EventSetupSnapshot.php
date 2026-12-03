<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

/** Portable event configuration only: never exports people, passwords, or sessions. */
class EventSetupSnapshot
{
    public const COLUMNS = [
        'events' => ['id', 'name', 'venue', 'start_date', 'end_date', 'status', 'minimum_required_booth_visits', 'quota_centerpiece', 'quota_big_four', 'quota_confirmed', 'quota_wildcard', 'total_required_booths', 'prize_code_validity_minutes', 'low_stock_threshold', 'booth_requirement_mode', 'centerpiece_always_included', 'is_live', 'system_status', 'launched_at', 'stopped_at', 'reopened_at', 'created_at', 'updated_at'],
        'event_days' => ['id', 'event_id', 'day_number', 'event_date', 'status', 'opened_at', 'closed_at', 'archived_at', 'created_at', 'updated_at'],
        'booths' => ['id', 'event_id', 'booth_name', 'booth_number', 'zone', 'category', 'description', 'use_custom_logo', 'logo_url', 'image_url', 'qr_code', 'code', 'short_code', 'status', 'sort_order', 'created_at', 'updated_at', 'deleted_at'],
        'event_required_booths' => ['id', 'event_id', 'booth_id', 'created_at', 'updated_at'],
        'evaluation_questions' => ['id', 'event_id', 'question', 'type', 'options', 'allow_other', 'required', 'is_active', 'sort_order', 'date_question_id', 'programs_by_date', 'created_at', 'updated_at'],
        'prizes' => ['id', 'event_id', 'event_day_id', 'name', 'description', 'type', 'initial_inventory', 'current_inventory', 'is_unlimited', 'probability_weight', 'value_tier', 'sort_order', 'is_active', 'created_at', 'updated_at'],
        'rewards' => ['id', 'event_id', 'name', 'value', 'stock', 'redeemed', 'is_active', 'created_at', 'updated_at'],
    ];

    public function directory(): string
    {
        return database_path('event-setup');
    }

    public function export(string $directory): array
    {
        $tables = DB::transaction(function () {
            $tables = [];
            foreach (self::COLUMNS as $table => $columns) {
                $tables[$table] = DB::table($table)->select($columns)->orderBy('id')->get()
                    ->map(fn ($row) => (array) $row)->all();
            }
            return $tables;
        });
        if (!$tables['events']) throw new RuntimeException('No event configuration exists to export.');
        $assets = [];
        File::ensureDirectoryExists($directory.'/assets');
        foreach ($tables['booths'] as &$booth) {
            foreach (['logo_url', 'image_url'] as $field) {
                if (empty($booth[$field])) continue;
                $path = ltrim((string) (parse_url(str_replace('\\', '/', $booth[$field]), PHP_URL_PATH) ?? ''), '/');
                if (str_contains($path, '..')) throw new RuntimeException('Invalid booth image path.');
                $source = public_path($path);
                if (!is_file($source)) {
                    $source = storage_path('app/public/'.preg_replace('#^storage/#', '', $path));
                }
                if (!is_file($source)) throw new RuntimeException("Missing image for booth {$booth['id']}: {$path}");
                $hash = hash_file('sha256', $source);
                $type = (new \finfo(FILEINFO_MIME_TYPE))->file($source);
                $extension = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'][$type] ?? null;
                if (!$extension) throw new RuntimeException('Unsupported booth image format: '.$path);
                $name = $hash.'.'.$extension;
                File::copy($source, $directory.'/assets/'.$name);
                $booth[$field] = 'booths/setup-'.$name;
                $assets[$name] = ['file' => $name, 'target' => $booth[$field], 'sha256' => $hash];
            }
        }
        unset($booth);
        $snapshot = ['version' => 1, 'exported_at' => now()->toIso8601String(), 'tables' => $tables, 'assets' => array_values($assets)];
        File::put($directory.'/snapshot.json', json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR).PHP_EOL);
        return array_map('count', $tables) + ['images' => count($assets)];
    }

    public function restore(string $directory, bool $skipExisting = false): bool
    {
        // A deliberate reset must stay empty across automatic startup restores.
        if ($skipExisting && \Illuminate\Support\Facades\Schema::hasTable('system_state')
            && DB::table('system_state')->where('key', 'setup_reset')->value('value') === 'true') {
            return false;
        }
        $snapshot = json_decode(File::get($directory.'/snapshot.json'), true, 512, JSON_THROW_ON_ERROR);
        if (($snapshot['version'] ?? null) !== 1 || array_keys($snapshot['tables'] ?? []) !== array_keys(self::COLUMNS)) {
            throw new RuntimeException('Unrecognized event setup snapshot.');
        }
        foreach ($snapshot['tables'] as $table => $rows) {
            foreach ($rows as $row) {
                if (array_diff(array_keys($row), self::COLUMNS[$table])) throw new RuntimeException('Unexpected snapshot fields.');
            }
        }
        foreach ($snapshot['assets'] as $asset) {
            $name = $asset['file'];
            if (!preg_match('/^[a-f0-9]{64}\.(png|jpg|webp)$/D', $name)
                || $asset['target'] !== 'booths/setup-'.$name
                || !is_file($directory.'/assets/'.$name)
                || hash_file('sha256', $directory.'/assets/'.$name) !== $asset['sha256']) {
                throw new RuntimeException('An image is missing or has an invalid checksum.');
            }
        }
        $existing = false;
        foreach (array_keys(self::COLUMNS) as $table) $existing = $existing || DB::table($table)->exists();
        if ($existing && !$skipExisting) {
            throw new RuntimeException('This database already has event data. Use a new empty database; existing records were not changed.');
        }
        // Also restores missing bundled images when a Docker volume hides image files.
        foreach ($snapshot['assets'] as $asset) {
            $target = public_path($asset['target']);
            File::ensureDirectoryExists(dirname($target));
            if (!is_file($target)) File::copy($directory.'/assets/'.$asset['file'], $target);
        }
        if ($existing) return false;
        DB::transaction(function () use ($snapshot) {
            // Insert all question IDs before linking the date/program relationship.
            $links = [];
            foreach ($snapshot['tables'] as $table => $rows) {
                foreach ($rows as $row) {
                    if ($table === 'prizes') {
                        $row['is_unlimited'] = false;
                        $row += PrizeInventory::defaults($row['name'], $row['type']);
                    }
                    if ($table === 'evaluation_questions') {
                        if ($row['date_question_id'] !== null) $links[$row['id']] = $row['date_question_id'];
                        $row['date_question_id'] = null;
                    }
                    DB::table($table)->insert($row);
                }
            }
            foreach ($links as $id => $dateId) DB::table('evaluation_questions')->where('id', $id)->update(['date_question_id' => $dateId]);
        });
        return true;
    }

    public function ensureAdmin(): ?string
    {
        if (DB::table('users')->where('is_admin', true)->exists()) return null;
        $password = Str::random(24);
        $email = 'admin@dost.gov.ph';
        if (DB::table('users')->where('email', $email)->exists()) {
            throw new RuntimeException('The setup admin email is already used by a non-admin account.');
        }
        $path = storage_path('app/setup-credentials.txt');
        File::ensureDirectoryExists(dirname($path));
        File::put($path, "Local administrator\nEmail: {$email}\nPassword: {$password}\n");
        chmod($path, 0600);
        DB::table('users')->insert(['name' => 'DOST Admin', 'email' => $email, 'password' => Hash::make($password), 'is_admin' => true, 'created_at' => now(), 'updated_at' => now()]);
        return $path;
    }
}
