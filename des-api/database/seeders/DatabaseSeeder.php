<?php

namespace Database\Seeders;

use App\Services\EventSetupSnapshot;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $snapshot = app(EventSetupSnapshot::class);
        $restored = $snapshot->restore($snapshot->directory(), true);
        $credentials = $snapshot->ensureAdmin();
        $this->command?->info($restored ? 'Shared event configuration restored.' : 'Existing event configuration preserved.');
        if ($credentials) $this->command?->info('New local admin login: '.$credentials);
    }
}
