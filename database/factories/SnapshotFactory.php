<?php

namespace Database\Factories;

use App\Enums\SnapshotStatus;
use App\Models\Droplet;
use App\Models\Snapshot;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Snapshot>
 */
class SnapshotFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'droplet_id' => Droplet::factory(),
            'name' => 'snap-'.fake()->unique()->numberBetween(1, 99999),
            'status' => SnapshotStatus::Ready,
        ];
    }
}
