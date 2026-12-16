<?php

namespace Database\Factories;

use App\Models\Image;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Image>
 */
class ImageFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $version = fake()->unique()->numberBetween(10, 99);

        return [
            'name' => "Debian {$version}",
            'alias' => "debian/{$version}/cloud",
            'distribution' => 'debian',
            'is_active' => true,
        ];
    }
}
