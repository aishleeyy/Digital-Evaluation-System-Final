<?php
namespace App\Console\Commands;

use App\Services\EventSetupSnapshot;
use Illuminate\Console\Command;

class ExportEventSetup extends Command
{
    protected $signature = 'event:export-setup {--path= : Destination directory}';
    protected $description = 'Export portable event configuration and booth images without participant or login data';

    public function handle(EventSetupSnapshot $snapshot): int
    {
        $counts = $snapshot->export($this->option('path') ?: $snapshot->directory());
        foreach ($counts as $table => $count) $this->line("{$table}: {$count}");
        $this->info('Event setup exported. No participant records, accounts, or session tokens were exported.');
        return self::SUCCESS;
    }
}
