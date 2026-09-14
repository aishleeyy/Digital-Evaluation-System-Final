<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::table('booths')
            ->where('category', 'centerpiece')
            ->where('zone', 'Zone U')
            ->update(['zone' => 'Centerpiece']);
    }

    public function down(): void
    {
        DB::table('booths')
            ->where('category', 'centerpiece')
            ->where('zone', 'Centerpiece')
            ->update(['zone' => 'Zone U']);
    }
};
