<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /** A fresh install gets one site and one admin. Sample data is opt-in: see DemoSeeder. */
    public function run(): void
    {
        $this->call(InitialSeeder::class);
    }
}
