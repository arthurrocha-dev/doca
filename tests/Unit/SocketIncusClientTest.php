<?php

namespace Tests\Unit;

use App\Incus\IncusException;
use App\Incus\InstanceSpec;
use App\Incus\InstanceStatus;
use App\Incus\InstanceType;
use App\Incus\PowerAction;
use App\Incus\SocketIncusClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SocketIncusClientTest extends TestCase
{
    private function client(): SocketIncusClient
    {
        return new SocketIncusClient(
            socket: '/var/lib/incus/unix.socket',
            project: 'doca',
            storagePool: 'tank',
            network: 'incusbr0',
            imageServer: 'https://images.linuxcontainers.org',
            operationTimeout: 600,
        );
    }

    private function protectedClient(): SocketIncusClient
    {
        return new SocketIncusClient(
            socket: '/var/lib/incus/unix.socket',
            project: 'doca',
            storagePool: 'tank',
            network: 'incusbr0',
            imageServer: 'https://images.linuxcontainers.org',
            operationTimeout: 600,
            maxProcesses: 2000,
            oomPriority: 500,
        );
    }

    private static function async(string $id): array
    {
        return ['type' => 'async', 'status_code' => 100, 'operation' => "/1.0/operations/{$id}", 'metadata' => ['id' => $id]];
    }

    private static function operationDone(string $status = 'Success', string $err = ''): array
    {
        return ['type' => 'sync', 'status_code' => 200, 'metadata' => ['status' => $status, 'err' => $err]];
    }

    public function test_creates_an_instance_with_limits_disk_network_and_cloud_init(): void
    {
        Http::fake([
            'incus/1.0/instances?*' => Http::response(self::async('op1'), 202),
            'incus/1.0/operations/op1/wait*' => Http::response(self::operationDone()),
        ]);

        $this->client()->createInstance(new InstanceSpec(
            name: 'web-1',
            type: InstanceType::VirtualMachine,
            imageAlias: 'ubuntu/24.04/cloud',
            vcpus: 2,
            memoryMb: 1024,
            diskGb: 20,
            cloudInitUserData: "#cloud-config\n{}",
        ));

        Http::assertSent(function (Request $request): bool {
            if ($request->method() !== 'POST') {
                return false;
            }

            $this->assertSame('http://incus/1.0/instances?project=doca', $request->url());
            $this->assertSame('web-1', $request['name']);
            $this->assertSame('virtual-machine', $request['type']);
            $this->assertSame(['type' => 'image', 'alias' => 'ubuntu/24.04/cloud', 'server' => 'https://images.linuxcontainers.org', 'protocol' => 'simplestreams'], $request['source']);
            $this->assertSame('2', $request['config']['limits.cpu']);
            $this->assertSame('1024MiB', $request['config']['limits.memory']);
            $this->assertSame("#cloud-config\n{}", $request['config']['cloud-init.user-data']);
            $this->assertSame(['type' => 'disk', 'path' => '/', 'pool' => 'tank', 'size' => '20GiB'], $request['devices']['root']);
            $this->assertSame('incusbr0', $request['devices']['eth0']['network']);

            return true;
        });

        Http::assertSent(fn (Request $request) => str_starts_with($request->url(), 'http://incus/1.0/operations/op1/wait?project=doca&timeout=600'));
    }

    public function test_new_containers_get_the_server_protection_limits(): void
    {
        Http::fake(['incus/*' => Http::response(['type' => 'sync', 'status_code' => 200, 'metadata' => []])]);

        $this->protectedClient()->createInstance(new InstanceSpec('c1', InstanceType::Container, 'debian/12/cloud', 1, 512, 10, ''));

        Http::assertSent(fn (Request $request) => $request['config']['limits.processes'] === '2000'
            && $request['config']['limits.memory.oom_priority'] === '500');
    }

    public function test_virtual_machines_get_oom_priority_but_no_process_limit(): void
    {
        Http::fake(['incus/*' => Http::response(['type' => 'sync', 'status_code' => 200, 'metadata' => []])]);

        $this->protectedClient()->createInstance(new InstanceSpec('vm1', InstanceType::VirtualMachine, 'debian/12/cloud', 1, 512, 10, ''));

        Http::assertSent(fn (Request $request) => ! array_key_exists('limits.processes', $request['config'])
            && $request['config']['limits.memory.oom_priority'] === '500');
    }

    public function test_protection_is_patched_into_an_existing_instance(): void
    {
        Http::fake(['incus/*' => Http::response(['type' => 'sync', 'status_code' => 200, 'metadata' => []])]);

        $this->protectedClient()->applyProtection('farol', InstanceType::Container);

        Http::assertSent(fn (Request $request) => $request->method() === 'PATCH'
            && $request->url() === 'http://incus/1.0/instances/farol?project=doca'
            && $request->data() === ['config' => ['limits.processes' => '2000', 'limits.memory.oom_priority' => '500']]);
    }

    public function test_containers_do_not_get_vm_only_settings(): void
    {
        Http::fake(['incus/*' => Http::response(['type' => 'sync', 'status_code' => 200, 'metadata' => []])]);

        $this->client()->createInstance(new InstanceSpec('c1', InstanceType::Container, 'debian/12/cloud', 1, 512, 10, ''));

        Http::assertSent(fn (Request $request) => ! array_key_exists('security.secureboot', $request['config']));
    }

    public function test_a_failed_operation_raises_an_exception(): void
    {
        Http::fake([
            'incus/1.0/instances/web-1/state*' => Http::response(self::async('op2'), 202),
            'incus/1.0/operations/op2/wait*' => Http::response(self::operationDone('Failure', 'Instance is busy')),
        ]);

        $this->expectException(IncusException::class);
        $this->expectExceptionMessage('Instance is busy');

        $this->client()->changePower('web-1', PowerAction::Restart);
    }

    public function test_an_error_response_raises_an_exception(): void
    {
        Http::fake(['incus/*' => Http::response(['type' => 'error', 'error' => 'Instance not found', 'error_code' => 404], 404)]);

        $this->expectException(IncusException::class);
        $this->expectExceptionMessage('Instance not found');

        $this->client()->deleteInstance('ghost');
    }

    public function test_power_actions_send_the_state_change(): void
    {
        Http::fake(['incus/*' => Http::response(['type' => 'sync', 'status_code' => 200, 'metadata' => []])]);

        $this->client()->changePower('web-1', PowerAction::Stop, force: true);

        Http::assertSent(fn (Request $request) => $request->method() === 'PUT'
            && $request->url() === 'http://incus/1.0/instances/web-1/state?project=doca'
            && $request['action'] === 'stop'
            && $request['force'] === true);
    }

    public function test_reads_status_and_first_global_ipv4(): void
    {
        Http::fake(['incus/1.0/instances/web-1/state*' => Http::response([
            'type' => 'sync',
            'metadata' => [
                'status' => 'Running',
                'network' => [
                    'lo' => ['addresses' => [['family' => 'inet', 'address' => '127.0.0.1', 'scope' => 'local']]],
                    'eth0' => ['addresses' => [
                        ['family' => 'inet6', 'address' => 'fe80::1', 'scope' => 'link'],
                        ['family' => 'inet', 'address' => '10.98.0.23', 'scope' => 'global'],
                    ]],
                ],
            ],
        ])]);

        $state = $this->client()->instanceState('web-1');

        $this->assertSame(InstanceStatus::Running, $state->status);
        $this->assertSame('10.98.0.23', $state->ipv4);
    }

    public function test_missing_instance_has_no_state(): void
    {
        Http::fake(['incus/*' => Http::response(['type' => 'error', 'error' => 'Not Found', 'error_code' => 404], 404)]);

        $this->assertNull($this->client()->instanceState('ghost'));
    }

    public function test_snapshot_operations(): void
    {
        Http::fake(['incus/*' => Http::response(['type' => 'sync', 'status_code' => 200, 'metadata' => []])]);

        $this->client()->createSnapshot('web-1', 'antes-do-upgrade');
        $this->client()->restoreSnapshot('web-1', 'antes-do-upgrade');
        $this->client()->deleteSnapshot('web-1', 'antes-do-upgrade');

        Http::assertSentInOrder([
            fn (Request $r) => $r->method() === 'POST' && $r->url() === 'http://incus/1.0/instances/web-1/snapshots?project=doca' && $r['name'] === 'antes-do-upgrade' && $r['stateful'] === false,
            fn (Request $r) => $r->method() === 'PUT' && $r->url() === 'http://incus/1.0/instances/web-1?project=doca' && $r['restore'] === 'antes-do-upgrade',
            fn (Request $r) => $r->method() === 'DELETE' && $r->url() === 'http://incus/1.0/instances/web-1/snapshots/antes-do-upgrade?project=doca',
        ]);
    }

    public function test_resize_patches_limits_and_the_whole_root_device(): void
    {
        Http::fake(['incus/*' => Http::response(['type' => 'sync', 'status_code' => 200, 'metadata' => []])]);

        $this->client()->resizeInstance('web-1', 4, 2048, 40);

        Http::assertSent(fn (Request $request) => $request->method() === 'PATCH'
            && $request->url() === 'http://incus/1.0/instances/web-1?project=doca'
            && $request['config'] === ['limits.cpu' => '4', 'limits.memory' => '2048MiB']
            && $request['devices'] === ['root' => ['type' => 'disk', 'path' => '/', 'pool' => 'tank', 'size' => '40GiB']]);
    }

    public function test_resize_without_disk_leaves_devices_alone(): void
    {
        Http::fake(['incus/*' => Http::response(['type' => 'sync', 'status_code' => 200, 'metadata' => []])]);

        $this->client()->resizeInstance('web-1', 1, 512);

        Http::assertSent(fn (Request $request) => $request->method() === 'PATCH' && ! array_key_exists('devices', $request->data()));
    }
}
