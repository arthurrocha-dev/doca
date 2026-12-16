<?php

namespace Database\Seeders;

use App\Incus\FakeIncusClient;
use App\Incus\IncusClient;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Dados iniciais da Doca: o catálogo sempre; a demonstração só no ambiente
     * local com o Incus simulado. Contas de usuário são criadas com
     * `make:filament-user` (nunca com senha fixa no código).
     */
    public function run(IncusClient $incus): void
    {
        $this->call(CatalogSeeder::class);

        if (app()->isLocal() && $incus instanceof FakeIncusClient) {
            $this->call(DemoSeeder::class);
        }
    }
}
