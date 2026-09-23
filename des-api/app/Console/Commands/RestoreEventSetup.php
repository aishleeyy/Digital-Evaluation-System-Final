<?php
namespace App\Console\Commands;

use App\Services\EventSetupSnapshot;
use Illuminate\Console\Command;

class RestoreEventSetup extends Command
{
    protected $signature = 'event:restore-setup {--path= : Snapshot directory} {--if-empty : Leave an existing installation unchanged}';
    protected $description = 'Install the bundled event setup into an empty database and prepare a local administrator';

    public function handle(EventSetupSnapshot $snapshot): int
    {
        try {
            $restored = $snapshot->restore($this->option('path') ?: $snapshot->directory(), (bool) $this->option('if-empty'));
            $credentials = $snapshot->ensureAdmin();
            $this->info($restored ? 'Current event setup and images restored.' : 'Existing event data preserved; missing bundled images checked.');
            if ($credentials) $this->info('New admin login saved locally in '.$credentials);
            return self::SUCCESS;
        } catch (\Throwable $exception) {
            $this->error($exception->getMessage());
            return self::FAILURE;
        }
    }
}
