<?php

namespace Tests\Feature;

use App\Enums\DropletStatus;
use App\Incus\FakeIncusClient;
use App\Incus\IncusClient;
use App\Models\Droplet;
use App\Models\Image;
use App\Models\Size;
use App\Models\Snapshot;
use App\Models\SshKey;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class SeedersTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_seeder_populates_droplets_in_several_states_matching_the_fake_incus(): void
    {
        $this->seed(DemoSeeder::class);

        $this->assertSame(4, Size::query()->count());
        $this->assertSame(4, Image::query()->count());
        $this->assertSame(2, SshKey::query()->count());
        $this->assertSame(4, Droplet::query()->count());
        $this->assertSame(3, Snapshot::query()->count());

        $this->assertSame(DropletStatus::Running, Droplet::query()->firstWhere('name', 'web-1')->status);
        $this->assertNotNull(Droplet::query()->firstWhere('name', 'web-1')->ipv4);
        $this->assertSame(DropletStatus::Stopped, Droplet::query()->firstWhere('name', 'lab-1')->status);
        $this->assertSame(DropletStatus::Error, Droplet::query()->firstWhere('name', 'teste-debian13')->status);

        // A sincronização com o Incus simulado não muda nada: os dois lados batem.
        $this->artisan('doca:sincronizar')->assertSuccessful();
        $this->assertSame(DropletStatus::Running, Droplet::query()->firstWhere('name', 'web-1')->status);
        $this->assertSame(DropletStatus::Stopped, Droplet::query()->firstWhere('name', 'lab-1')->status);

        $this->assertLessThanOrEqual(config('doca.capacity.memory_mb'), Droplet::allocated()['memory_mb']);
    }

    public function test_demo_seeder_is_idempotent(): void
    {
        $this->seed(DemoSeeder::class);
        $this->seed(DemoSeeder::class);

        $this->assertSame(4, Droplet::query()->count());
        $this->assertSame(2, SshKey::query()->count());
        $this->assertSame(3, Snapshot::query()->count());
    }

    public function test_demo_seeder_refuses_to_run_against_a_real_incus(): void
    {
        $this->app->instance(IncusClient::class, $this->createStub(IncusClient::class));

        $this->expectException(RuntimeException::class);

        $this->seed(DemoSeeder::class);
    }

    public function test_default_seeder_outside_local_only_loads_the_catalog(): void
    {
        $this->assertInstanceOf(FakeIncusClient::class, app(IncusClient::class));

        $this->seed(DatabaseSeeder::class);

        $this->assertSame(4, Size::query()->count());
        $this->assertSame(0, Droplet::query()->count());
    }
}
