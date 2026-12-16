<?php

namespace Database\Factories;

use App\Enums\DropletStatus;
use App\Incus\InstanceType;
use App\Models\Droplet;
use App\Models\Image;
use App\Models\Size;
use App\Models\SshKey;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Droplet>
 */
class DropletFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'web-'.fake()->unique()->numberBetween(1, 99999),
            'type' => InstanceType::Container,
            'image_id' => Image::factory(),
            'size_id' => Size::factory(),
            'username' => 'arthur',
            'status' => DropletStatus::Provisioning,
        ];
    }

    public function withKey(): static
    {
        return $this->afterCreating(fn (Droplet $droplet) => $droplet->sshKeys()->attach(SshKey::factory()->create()));
    }

    public function status(DropletStatus $status): static
    {
        return $this->state(['status' => $status]);
    }
}
