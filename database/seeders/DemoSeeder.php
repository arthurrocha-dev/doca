<?php

namespace Database\Seeders;

use App\Enums\DropletStatus;
use App\Enums\SnapshotStatus;
use App\Incus\FakeIncusClient;
use App\Incus\IncusClient;
use App\Incus\InstanceType;
use App\Incus\PowerAction;
use App\Models\Droplet;
use App\Models\Image;
use App\Models\Size;
use App\Models\SshKey;
use Database\Factories\SshKeyFactory;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Dados de demonstração: chaves, droplets em vários estados e snapshots.
 * Só roda com o Incus simulado, para nunca criar máquinas de verdade.
 */
class DemoSeeder extends Seeder
{
    /**
     * @var list<array{name: string, image: string, size: string, type: InstanceType, status: DropletStatus, snapshots?: list<string>, error?: string}>
     */
    private const array DROPLETS = [
        ['name' => 'web-1', 'image' => 'ubuntu/24.04/cloud', 'size' => 'Pequeno', 'type' => InstanceType::Container, 'status' => DropletStatus::Running, 'snapshots' => ['antes-do-nginx', 'snap-20261210-0900']],
        ['name' => 'db-1', 'image' => 'debian/12/cloud', 'size' => 'Médio', 'type' => InstanceType::VirtualMachine, 'status' => DropletStatus::Running, 'snapshots' => ['antes-do-upgrade-pg']],
        ['name' => 'lab-1', 'image' => 'ubuntu/22.04/cloud', 'size' => 'Mínimo', 'type' => InstanceType::Container, 'status' => DropletStatus::Stopped],
        ['name' => 'teste-debian13', 'image' => 'debian/13/cloud', 'size' => 'Mínimo', 'type' => InstanceType::Container, 'status' => DropletStatus::Error, 'error' => 'Failed creating instance from image: Image not found (simulado)'],
    ];

    public function run(IncusClient $incus): void
    {
        if (! $incus instanceof FakeIncusClient) {
            throw new RuntimeException('O DemoSeeder só roda com DOCA_INCUS_DRIVER=fake: ele não cria máquinas de verdade.');
        }

        $this->call(CatalogSeeder::class);

        $keys = collect(['notebook', 'desktop'])->map(fn (string $name): SshKey => SshKey::query()->firstOrCreate(
            ['name' => "{$name} (demo)"],
            ['public_key' => SshKeyFactory::ed25519("arthur@{$name}")],
        ));

        foreach (self::DROPLETS as $definition) {
            if (Droplet::query()->where('name', $definition['name'])->exists()) {
                continue;
            }

            $droplet = Droplet::query()->create([
                'name' => $definition['name'],
                'type' => $definition['type'],
                'image_id' => Image::query()->where('alias', $definition['image'])->value('id'),
                'size_id' => Size::query()->where('name', $definition['size'])->value('id'),
                'username' => 'arthur',
                'status' => DropletStatus::Provisioning,
            ]);
            $droplet->sshKeys()->attach($keys->pluck('id')->all());

            if ($definition['status'] === DropletStatus::Error) {
                $droplet->update(['status' => DropletStatus::Error, 'last_error' => $definition['error']]);

                continue;
            }

            $this->createInFakeIncus($incus, $droplet->load(['image', 'size', 'sshKeys']), $definition);
        }
    }

    /**
     * @param  array{status: DropletStatus, snapshots?: list<string>}  $definition
     */
    private function createInFakeIncus(FakeIncusClient $incus, Droplet $droplet, array $definition): void
    {
        if ($incus->instanceState($droplet->name) === null) {
            $incus->createInstance($droplet->toInstanceSpec());
        }

        foreach ($definition['snapshots'] ?? [] as $name) {
            $incus->createSnapshot($droplet->name, $name);
            $droplet->snapshots()->create(['name' => $name, 'status' => SnapshotStatus::Ready]);
        }

        if ($definition['status'] === DropletStatus::Running) {
            $incus->changePower($droplet->name, PowerAction::Start);
        }

        $state = $incus->instanceState($droplet->name);

        $droplet->update([
            'status' => DropletStatus::fromInstance($state->status),
            'ipv4' => $state->ipv4,
            'provisioned_at' => now()->subDays(random_int(1, 20)),
        ]);
    }
}
