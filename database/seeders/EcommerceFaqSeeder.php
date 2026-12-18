<?php

namespace Database\Seeders;

use App\Models\EcommerceFaq;
use Illuminate\Database\Seeder;

class EcommerceFaqSeeder extends Seeder
{
    /**
     * Seed 23 daftar FAQ awal Syihab Store.
     */
    public function run(): void
    {
        $inserted = EcommerceFaq::seedDefaultsIfMissing();
        $this->command?->info("EcommerceFaqSeeder: {$inserted} FAQ baru ditambahkan.");
    }
}
