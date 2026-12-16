<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Dados iniciais da Doca. Contas de usuário são criadas com `make:filament-user`.
     */
    public function run(): void
    {
        $this->call(CatalogSeeder::class);
    }
}
