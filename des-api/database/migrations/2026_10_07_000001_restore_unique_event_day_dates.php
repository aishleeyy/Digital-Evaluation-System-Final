<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const INDEX = 'event_days_event_id_event_date_unique';

    public function up(): void
    {
        $duplicateDatesExist = DB::table('event_days')
            ->select('event_id', 'event_date')
            ->groupBy('event_id', 'event_date')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        // Preserve any duplicate historical rows already created. The API
        // rejects new duplicates under an event row lock even when this index
        // cannot safely be installed on a database containing legacy dupes.
        if ($duplicateDatesExist) {
            return;
        }

        Schema::table('event_days', function (Blueprint $table) {
            $table->unique(['event_id', 'event_date'], self::INDEX);
        });
    }

    public function down(): void
    {
        $indexExists = collect(Schema::getIndexes('event_days'))
            ->contains(fn (array $index) => $index['name'] === self::INDEX);

        if ($indexExists) {
            Schema::table('event_days', function (Blueprint $table) {
                $table->dropUnique(self::INDEX);
            });
        }
    }
};
