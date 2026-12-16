<?php

namespace App\Incus;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Fala com a API REST do Incus pelo socket unix local. Quem tem acesso a esse
 * socket controla o servidor inteiro, por isso ele nunca é exposto na rede.
 */
class SocketIncusClient implements IncusClient
{
    public function __construct(
        private readonly string $socket,
        private readonly string $project,
        private readonly string $storagePool,
        private readonly string $network,
        private readonly string $imageServer,
        private readonly int $operationTimeout,
        private readonly int $maxProcesses = 0,
        private readonly int $oomPriority = 0,
    ) {}

    public function createInstance(InstanceSpec $spec): void
    {
        $this->run('post', '/1.0/instances', [
            'name' => $spec->name,
            'type' => $spec->type->value,
            'source' => [
                'type' => 'image',
                'alias' => $spec->imageAlias,
                'server' => $this->imageServer,
                'protocol' => 'simplestreams',
            ],
            'config' => [
                'limits.cpu' => (string) $spec->vcpus,
                'limits.memory' => "{$spec->memoryMb}MiB",
                'cloud-init.user-data' => $spec->cloudInitUserData,
                'security.secureboot' => $spec->type === InstanceType::VirtualMachine ? 'false' : null,
                'user.managed-by' => 'doca',
                ...$this->protectionConfig($spec->type),
            ],
            'devices' => [
                'root' => [
                    'type' => 'disk',
                    'path' => '/',
                    'pool' => $this->storagePool,
                    'size' => "{$spec->diskGb}GiB",
                ],
                'eth0' => [
                    'type' => 'nic',
                    'name' => 'eth0',
                    'network' => $this->network,
                ],
            ],
        ]);
    }

    public function applyProtection(string $instance, InstanceType $type): void
    {
        // PATCH mexe só nas chaves enviadas; o resto da configuração fica.
        $this->run('patch', $this->instancePath($instance), [
            'config' => $this->protectionConfig($type),
        ]);
    }

    public function resizeInstance(string $instance, int $vcpus, int $memoryMb, ?int $diskGb = null): void
    {
        // PATCH mescla: só as chaves enviadas mudam. O dispositivo root vai
        // inteiro porque o Incus troca o dispositivo todo, não só o campo.
        $this->run('patch', $this->instancePath($instance), [
            'config' => [
                'limits.cpu' => (string) $vcpus,
                'limits.memory' => "{$memoryMb}MiB",
            ],
            'devices' => $diskGb === null ? null : [
                'root' => [
                    'type' => 'disk',
                    'path' => '/',
                    'pool' => $this->storagePool,
                    'size' => "{$diskGb}GiB",
                ],
            ],
        ]);
    }

    public function changePower(string $instance, PowerAction $action, bool $force = false): void
    {
        $this->run('put', $this->instancePath($instance).'/state', [
            'action' => $action->value,
            'timeout' => 60,
            'force' => $force,
        ]);
    }

    public function deleteInstance(string $instance): void
    {
        $this->run('delete', $this->instancePath($instance));
    }

    public function instanceState(string $instance): ?InstanceState
    {
        $response = $this->send('get', $this->instancePath($instance).'/state');

        if ($response->status() === 404) {
            return null;
        }

        $metadata = $this->metadata($response);

        return new InstanceState(
            status: InstanceStatus::fromIncus((string) ($metadata['status'] ?? '')),
            ipv4: $this->firstGlobalIpv4($metadata['network'] ?? []),
        );
    }

    public function createSnapshot(string $instance, string $snapshot): void
    {
        $this->run('post', $this->instancePath($instance).'/snapshots', [
            'name' => $snapshot,
            'stateful' => false,
        ]);
    }

    public function restoreSnapshot(string $instance, string $snapshot): void
    {
        // PUT na instância com "restore" volta ao snapshot; o restante da
        // configuração enviada é ignorado pelo Incus nessa chamada.
        $this->run('put', $this->instancePath($instance), [
            'restore' => $snapshot,
        ]);
    }

    public function deleteSnapshot(string $instance, string $snapshot): void
    {
        $this->run('delete', $this->instancePath($instance).'/snapshots/'.rawurlencode($snapshot));
    }

    /**
     * Limites que protegem o servidor de um droplet descontrolado. O teto de
     * processos só existe para containers (numa VM o kernel é dela).
     *
     * @return array<string, string|null>
     */
    private function protectionConfig(InstanceType $type): array
    {
        return [
            'limits.processes' => $type === InstanceType::Container && $this->maxProcesses > 0 ? (string) $this->maxProcesses : null,
            'limits.memory.oom_priority' => (string) $this->oomPriority,
        ];
    }

    /**
     * Envia a requisição e, se o Incus devolver uma operação assíncrona,
     * espera ela terminar.
     *
     * @param  array<string, mixed>|null  $body
     */
    private function run(string $method, string $path, ?array $body = null): void
    {
        $response = $this->send($method, $path, $body);
        $this->metadata($response);

        if ($response->json('type') === 'async') {
            $this->waitFor((string) $response->json('operation'));
        }
    }

    private function waitFor(string $operation): void
    {
        $response = $this->send('get', $operation.'/wait', query: ['timeout' => $this->operationTimeout]);
        $metadata = $this->metadata($response);

        if (($metadata['status'] ?? null) !== 'Success') {
            throw new IncusException('Operação do Incus falhou: '.($metadata['err'] ?? $metadata['status'] ?? 'motivo desconhecido'));
        }
    }

    /**
     * @param  array<string, mixed>|null  $body
     * @param  array<string, mixed>  $query
     */
    private function send(string $method, string $path, ?array $body = null, array $query = []): Response
    {
        $query = ['project' => $this->project, ...$query];
        $url = $path.'?'.http_build_query($query);

        try {
            return match ($method) {
                'get' => $this->http()->get($url),
                'post' => $this->http()->post($url, $this->withoutNulls($body ?? [])),
                'put' => $this->http()->put($url, $this->withoutNulls($body ?? [])),
                'patch' => $this->http()->patch($url, $this->withoutNulls($body ?? [])),
                'patch' => $this->http()->patch($url, $this->withoutNulls($body ?? [])),
                'delete' => $this->http()->delete($url),
            };
        } catch (ConnectionException $exception) {
            throw new IncusException('Não foi possível falar com o Incus pelo socket '.$this->socket.'.', previous: $exception);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function metadata(Response $response): array
    {
        if ($response->failed() || $response->json('type') === 'error') {
            throw new IncusException(
                'O Incus recusou: '.($response->json('error') ?: "HTTP {$response->status()}"),
                $response->status(),
            );
        }

        return (array) $response->json('metadata', []);
    }

    /**
     * @param  array<string, mixed>  $network
     */
    private function firstGlobalIpv4(array $network): ?string
    {
        foreach ($network as $interface => $details) {
            if ($interface === 'lo') {
                continue;
            }

            foreach ($details['addresses'] ?? [] as $address) {
                if (($address['family'] ?? null) === 'inet' && ($address['scope'] ?? null) === 'global') {
                    return $address['address'];
                }
            }
        }

        return null;
    }

    private function instancePath(string $instance): string
    {
        return '/1.0/instances/'.rawurlencode($instance);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function withoutNulls(array $data): array
    {
        return array_map(
            fn ($value) => is_array($value) ? $this->withoutNulls($value) : $value,
            array_filter($data, fn ($value) => $value !== null),
        );
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl('http://incus')
            ->withOptions(['curl' => [CURLOPT_UNIX_SOCKET_PATH => $this->socket]])
            ->acceptJson()
            ->asJson()
            ->connectTimeout(5)
            ->timeout($this->operationTimeout + 30);
    }
}
