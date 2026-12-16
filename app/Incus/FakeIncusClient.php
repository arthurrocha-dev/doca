<?php

namespace App\Incus;

use Illuminate\Contracts\Cache\Repository;

/**
 * Incus simulado para desenvolver e testar sem instalar nada. Guarda as
 * instâncias no cache, então o estado sobrevive entre requisições no Sail.
 */
class FakeIncusClient implements IncusClient
{
    private const string KEY = 'doca:fake-incus';

    /**
     * Próxima chamada que deve falhar, para testar o tratamento de erro.
     */
    private ?string $failNext = null;

    public function __construct(private readonly Repository $cache) {}

    public function failNextCall(string $message = 'Falha simulada do Incus'): void
    {
        $this->failNext = $message;
    }

    public function createInstance(InstanceSpec $spec): void
    {
        $this->guard();
        $instances = $this->instances();

        if (isset($instances[$spec->name])) {
            throw new IncusException("Já existe uma instância chamada {$spec->name}.", 409);
        }

        $instances[$spec->name] = [
            'spec' => [
                'type' => $spec->type->value,
                'image' => $spec->imageAlias,
                'vcpus' => $spec->vcpus,
                'memory_mb' => $spec->memoryMb,
                'disk_gb' => $spec->diskGb,
                'user_data' => $spec->cloudInitUserData,
            ],
            'status' => InstanceStatus::Stopped->value,
            'ipv4' => $this->nextIpv4($instances),
            'snapshots' => [],
            'protected' => true,
        ];

        $this->save($instances);
    }

    public function changePower(string $instance, PowerAction $action, bool $force = false): void
    {
        $this->guard();
        $instances = $this->instances();
        $this->mustExist($instances, $instance);

        $instances[$instance]['status'] = $action === PowerAction::Stop
            ? InstanceStatus::Stopped->value
            : InstanceStatus::Running->value;

        $this->save($instances);
    }

    public function resizeInstance(string $instance, int $vcpus, int $memoryMb, ?int $diskGb = null): void
    {
        $this->guard();
        $instances = $this->instances();
        $this->mustExist($instances, $instance);

        if ($instances[$instance]['status'] === InstanceStatus::Running->value) {
            throw new IncusException('A instância precisa estar desligada para ser redimensionada.', 400);
        }

        if ($diskGb !== null && $diskGb < $instances[$instance]['spec']['disk_gb']) {
            throw new IncusException('O disco não pode diminuir.', 400);
        }

        $instances[$instance]['spec']['vcpus'] = $vcpus;
        $instances[$instance]['spec']['memory_mb'] = $memoryMb;
        $instances[$instance]['spec']['disk_gb'] = $diskGb ?? $instances[$instance]['spec']['disk_gb'];
        $this->save($instances);
    }

    public function deleteInstance(string $instance): void
    {
        $this->guard();
        $instances = $this->instances();
        $this->mustExist($instances, $instance);

        if ($instances[$instance]['status'] === InstanceStatus::Running->value) {
            throw new IncusException('A instância precisa estar desligada para ser excluída.', 400);
        }

        unset($instances[$instance]);
        $this->save($instances);
    }

    public function applyProtection(string $instance, InstanceType $type): void
    {
        $this->guard();
        $instances = $this->instances();
        $this->mustExist($instances, $instance);

        $instances[$instance]['protected'] = true;
        $this->save($instances);
    }

    public function instanceState(string $instance): ?InstanceState
    {
        $this->guard();
        $data = $this->instances()[$instance] ?? null;

        if ($data === null) {
            return null;
        }

        $status = InstanceStatus::from($data['status']);

        return new InstanceState($status, $status === InstanceStatus::Running ? $data['ipv4'] : null);
    }

    public function createSnapshot(string $instance, string $snapshot): void
    {
        $this->guard();
        $instances = $this->instances();
        $this->mustExist($instances, $instance);

        if (in_array($snapshot, $instances[$instance]['snapshots'], true)) {
            throw new IncusException("Snapshot {$snapshot} já existe.", 409);
        }

        $instances[$instance]['snapshots'][] = $snapshot;
        $this->save($instances);
    }

    public function restoreSnapshot(string $instance, string $snapshot): void
    {
        $this->guard();
        $instances = $this->instances();
        $this->mustExist($instances, $instance);
        $this->mustHaveSnapshot($instances, $instance, $snapshot);
    }

    public function deleteSnapshot(string $instance, string $snapshot): void
    {
        $this->guard();
        $instances = $this->instances();
        $this->mustExist($instances, $instance);
        $this->mustHaveSnapshot($instances, $instance, $snapshot);

        $instances[$instance]['snapshots'] = array_values(array_diff($instances[$instance]['snapshots'], [$snapshot]));
        $this->save($instances);
    }

    /**
     * Instâncias simuladas, para inspeção nos testes.
     *
     * @return array<string, array<string, mixed>>
     */
    public function instances(): array
    {
        return $this->cache->get(self::KEY, []);
    }

    private function guard(): void
    {
        if ($this->failNext !== null) {
            $message = $this->failNext;
            $this->failNext = null;

            throw new IncusException($message);
        }
    }

    /**
     * @param  array<string, array<string, mixed>>  $instances
     */
    private function mustExist(array $instances, string $instance): void
    {
        if (! isset($instances[$instance])) {
            throw IncusException::notFound("instância {$instance}");
        }
    }

    /**
     * @param  array<string, array<string, mixed>>  $instances
     */
    private function mustHaveSnapshot(array $instances, string $instance, string $snapshot): void
    {
        if (! in_array($snapshot, $instances[$instance]['snapshots'], true)) {
            throw IncusException::notFound("snapshot {$instance}/{$snapshot}");
        }
    }

    /**
     * @param  array<string, array<string, mixed>>  $instances
     */
    private function nextIpv4(array $instances): string
    {
        $used = array_column($instances, 'ipv4');

        for ($host = 10; $host < 250; $host++) {
            if (! in_array("10.98.0.{$host}", $used, true)) {
                return "10.98.0.{$host}";
            }
        }

        throw new IncusException('Sem IPs livres na rede simulada.');
    }

    /**
     * @param  array<string, array<string, mixed>>  $instances
     */
    private function save(array $instances): void
    {
        $this->cache->forever(self::KEY, $instances);
    }
}
