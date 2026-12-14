<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Popula o banco da aplicação.
     */
    public function run(): void
    {
        $this->call(DestinationCatalogSeeder::class);
    }
}
