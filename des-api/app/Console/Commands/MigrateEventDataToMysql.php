<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class MigrateEventDataToMysql extends Command
{
    protected $signature = 'event:migrate-to-mysql
        {--erase-target : Confirm that the configured MySQL destination may be rebuilt}';

    protected $description = 'Back up SQLite, rebuild the event MySQL schema, and copy persistent application data';

    public function handle(): int
    {
        if (config('database.default') !== 'sqlite') {
            $this->error('The source connection must still be SQLite. No changes were made.');
            return self::FAILURE;
        }

        if (!$this->option('erase-target')) {
            $this->error('Pass --erase-target to acknowledge that only the configured MySQL destination will be rebuilt.');
            return self::FAILURE;
        }

        $sourcePath = (string) config('database.connections.sqlite.database');

        if (!is_file($sourcePath)) {
            throw new RuntimeException("SQLite source not found: {$sourcePath}");
        }

        /* Prove the destination credentials work before creating the backup or
           issuing any schema command. */
        DB::connection('mysql_event')->select('SELECT 1');

        $backupPath = database_path(
            'database-before-mysql-migration-'.now()->format('Ymd-His').'.sqlite'
        );

        if (!copy($sourcePath, $backupPath)) {
            throw new RuntimeException('Could not create the SQLite safety backup.');
        }

        $this->info("SQLite safety backup: {$backupPath}");

        $exitCode = Artisan::call('migrate:fresh', [
            '--database' => 'mysql_event',
            '--force' => true,
        ]);

        $this->output->write(Artisan::output());

        if ($exitCode !== self::SUCCESS) {
            throw new RuntimeException('MySQL schema migration failed. SQLite remains unchanged.');
        }

        $sourceTables = Schema::connection('sqlite')->getTableListing();
        $targetTables = Schema::connection('mysql_event')->getTableListing();
        $skipped = [
            'migrations',
            'cache',
            'cache_locks',
            'sessions',
            'jobs',
            'job_batches',
            'failed_jobs',
        ];

        DB::connection('mysql_event')->statement('SET FOREIGN_KEY_CHECKS=0');

        try {
            foreach ($sourceTables as $table) {
                if (
                    in_array($table, $skipped, true)
                    || !in_array($table, $targetTables, true)
                ) {
                    continue;
                }

                DB::connection('mysql_event')->table($table)->truncate();
                $copied = 0;

                DB::connection('sqlite')
                    ->table($table)
                    ->orderByRaw('rowid')
                    ->chunk(250, function ($rows) use ($table, &$copied): void {
                        $payload = $rows
                            ->map(fn (object $row): array => (array) $row)
                            ->all();

                        if ($payload !== []) {
                            DB::connection('mysql_event')->table($table)->insert($payload);
                            $copied += count($payload);
                        }
                    });

                $this->line("{$table}: {$copied} rows");
            }
        } finally {
            DB::connection('mysql_event')->statement('SET FOREIGN_KEY_CHECKS=1');
        }

        $this->newLine();
        $this->info('Copy completed. SQLite was not modified. Verify MySQL before changing DB_CONNECTION.');

        return self::SUCCESS;
    }
}
