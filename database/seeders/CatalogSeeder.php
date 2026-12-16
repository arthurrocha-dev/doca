<?php

namespace Database\Seeders;

use App\Models\Image;
use App\Models\Size;
use Illuminate\Database\Seeder;

/**
 * Tamanhos e imagens iniciais. Os tamanhos cabem num servidor de ~8 GB de RAM.
 */
class CatalogSeeder extends Seeder
{
    public function run(): void
    {
        $sizes = [
            ['name' => 'Mínimo', 'vcpus' => 1, 'memory_mb' => 512, 'disk_gb' => 10],
            ['name' => 'Pequeno', 'vcpus' => 1, 'memory_mb' => 1024, 'disk_gb' => 20],
            ['name' => 'Médio', 'vcpus' => 2, 'memory_mb' => 2048, 'disk_gb' => 40],
            ['name' => 'Grande', 'vcpus' => 2, 'memory_mb' => 4096, 'disk_gb' => 80],
        ];

        foreach ($sizes as $size) {
            Size::query()->firstOrCreate(['name' => $size['name']], $size);
        }

        $images = [
            ['name' => 'Ubuntu 24.04 LTS', 'alias' => 'ubuntu/24.04/cloud', 'distribution' => 'ubuntu'],
            ['name' => 'Ubuntu 22.04 LTS', 'alias' => 'ubuntu/22.04/cloud', 'distribution' => 'ubuntu'],
            ['name' => 'Debian 13', 'alias' => 'debian/13/cloud', 'distribution' => 'debian'],
            ['name' => 'Debian 12', 'alias' => 'debian/12/cloud', 'distribution' => 'debian'],
        ];

        foreach ($images as $image) {
            Image::query()->firstOrCreate(['alias' => $image['alias']], $image);
        }
    }
}
