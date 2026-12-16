<?php

namespace Database\Factories;

use App\Models\Size;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Size>
 */
class SizeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Tamanho '.fake()->unique()->numberBetween(1, 9999),
            'vcpus' => 1,
            'memory_mb' => 1024,
            'disk_gb' => 20,
            'is_active' => true,
        ];
    }
}
