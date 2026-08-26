<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        User::updateOrCreate(
            [
                'email' => 'admin@dost.gov.ph',
            ],
            [
                'name' => 'DOST Admin',

                'password' => Hash::make(
                    'password'
                ),

                'is_admin' => true,
            ]
        );

        $this->call([
            BoothSeeder::class,
            EvaluationPrizeSeeder::class,
        ]);

        /*
         * IMPORTANT:
         *
         * Event days are intentionally NOT generated here.
         *
         * An empty event_days table is completely valid.
         *
         * Deleted Event Days must remain deleted.
         */
    }
}