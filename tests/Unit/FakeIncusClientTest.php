<?php

namespace Tests\Unit;

use App\Incus\FakeIncusClient;
use App\Incus\IncusClient;
use App\Incus\IncusException;
use App\Incus\InstanceSpec;
use App\Incus\InstanceStatus;
use App\Incus\InstanceType;
use App\Incus\PowerAction;
use Tests\TestCase;

class FakeIncusClientTest extends TestCase
{
    private function spec(string $name = 'web-1'): InstanceSpec
    {
        return new InstanceSpec($name, InstanceType::Container, 'ubuntu/24.04/cloud', 1, 512, 10, '');
    }

    public function test_the_fake_driver_is_bound_in_tests(): void
    {
        $this->assertInstanceOf(FakeIncusClient::class, app(IncusClient::class));
    }

    public function test_lifecycle_of_an_instance(): void
    {
        $incus = app(IncusClient::class);

        $incus->createInstance($this->spec());
        $this->assertSame(InstanceStatus::Stopped, $incus->instanceState('web-1')->status);
        $this->assertNull($incus->instanceState('web-1')->ipv4);

        $incus->changePower('web-1', PowerAction::Start);
        $this->assertSame(InstanceStatus::Running, $incus->instanceState('web-1')->status);
        $this->assertSame('10.98.0.10', $incus->instanceState('web-1')->ipv4);

        $incus->createSnapshot('web-1', 's1');
        $incus->restoreSnapshot('web-1', 's1');
        $incus->deleteSnapshot('web-1', 's1');

        $incus->changePower('web-1', PowerAction::Stop);
        $incus->deleteInstance('web-1');
        $this->assertNull($incus->instanceState('web-1'));
    }

    public function test_refuses_to_delete_a_running_instance(): void
    {
        $incus = app(IncusClient::class);
        $incus->createInstance($this->spec());
        $incus->changePower('web-1', PowerAction::Start);

        $this->expectException(IncusException::class);
        $incus->deleteInstance('web-1');
    }

    public function test_can_be_told_to_fail_once(): void
    {
        $incus = app(IncusClient::class);
        $incus->failNextCall('disco cheio');

        try {
            $incus->createInstance($this->spec());
            $this->fail('Deveria ter falhado.');
        } catch (IncusException $exception) {
            $this->assertSame('disco cheio', $exception->getMessage());
        }

        $incus->createInstance($this->spec());
        $this->assertNotNull($incus->instanceState('web-1'));
    }
}
