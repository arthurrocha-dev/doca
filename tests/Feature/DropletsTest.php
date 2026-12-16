<?php

namespace Tests\Feature;

use App\Enums\DropletStatus;
use App\Enums\DropletTask;
use App\Filament\Resources\Droplets\Pages\CreateDroplet;
use App\Filament\Resources\Droplets\Pages\ListDroplets;
use App\Filament\Resources\Droplets\Pages\ViewDroplet;
use App\Incus\FakeIncusClient;
use App\Incus\IncusClient;
use App\Incus\InstanceType;
use App\Incus\PowerAction;
use App\Jobs\ChangeDropletPower;
use App\Jobs\ProvisionDroplet;
use App\Models\Droplet;
use App\Models\Image;
use App\Models\Size;
use App\Models\SshKey;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class DropletsTest extends TestCase
{
    use RefreshDatabase;

    private FakeIncusClient $incus;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs($this->owner());
        $this->incus = app(IncusClient::class);
        config(['doca.capacity.memory_mb' => 4096, 'doca.capacity.disk_gb' => 100, 'doca.ssh_jump_host' => 'harvox@harvox-lab']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function formData(array $overrides = []): array
    {
        return [
            'name' => 'web-1',
            'type' => InstanceType::Container->value,
            'image_id' => Image::factory()->create(['alias' => 'ubuntu/24.04/cloud'])->id,
            'size_id' => Size::factory()->create(['vcpus' => 2, 'memory_mb' => 1024, 'disk_gb' => 20])->id,
            'username' => 'arthur',
            'sshKeys' => [SshKey::factory()->create()->id],
            ...$overrides,
        ];
    }

    private function runningDroplet(string $name = 'web-1'): Droplet
    {
        $droplet = Droplet::factory()->withKey()->create(['name' => $name]);
        (new ProvisionDroplet($droplet))->handle($this->incus);

        return $droplet->fresh();
    }

    public function test_list_and_view_pages_load(): void
    {
        $droplet = $this->runningDroplet();

        $this->get('/admin/droplets')->assertOk()->assertSee('web-1')->assertSee('10.98.0.10');
        $this->get("/admin/droplets/{$droplet->id}")->assertOk()->assertSee('ssh -J harvox@harvox-lab arthur@10.98.0.10');
        $this->get('/admin/droplets/criar')->assertOk();
    }

    public function test_creating_a_droplet_provisions_it_in_incus(): void
    {
        $data = $this->formData();

        Livewire::test(CreateDroplet::class)
            ->fillForm($data)
            ->call('create')
            ->assertHasNoFormErrors();

        $droplet = Droplet::query()->sole();
        $this->assertSame(DropletStatus::Running, $droplet->status);
        $this->assertSame('10.98.0.10', $droplet->ipv4);
        $this->assertNotNull($droplet->provisioned_at);
        $this->assertCount(1, $droplet->sshKeys);

        $instance = $this->incus->instances()['web-1'];
        $this->assertSame('container', $instance['spec']['type']);
        $this->assertSame('ubuntu/24.04/cloud', $instance['spec']['image']);
        $this->assertSame([2, 1024, 20], [$instance['spec']['vcpus'], $instance['spec']['memory_mb'], $instance['spec']['disk_gb']]);
        $this->assertStringStartsWith("#cloud-config\n", $instance['spec']['user_data']);
        $this->assertStringContainsString(SshKey::query()->sole()->public_key, $instance['spec']['user_data']);
    }

    public function test_cloud_init_creates_a_sudo_user_with_keys_and_no_password_login(): void
    {
        $droplet = Droplet::factory()->withKey()->create(['name' => 'db-1', 'username' => 'deploy']);

        $userData = $droplet->toInstanceSpec()->cloudInitUserData;
        $config = json_decode(substr($userData, strlen("#cloud-config\n")), true);

        $this->assertSame('db-1', $config['hostname']);
        $this->assertSame('deploy', $config['users'][0]['name']);
        $this->assertTrue($config['users'][0]['lock_passwd']);
        $this->assertSame([$droplet->sshKeys->first()->public_key], $config['users'][0]['ssh_authorized_keys']);
        $this->assertFalse($config['ssh_pwauth']);
        $this->assertTrue($config['disable_root']);
    }

    public function test_validates_name_username_and_keys(): void
    {
        Livewire::test(CreateDroplet::class)
            ->fillForm($this->formData(['name' => 'Web_1', 'username' => 'root', 'sshKeys' => []]))
            ->call('create')
            ->assertHasFormErrors(['name', 'username', 'sshKeys']);

        $this->assertSame(0, Droplet::query()->count());
    }

    public function test_refuses_a_droplet_that_does_not_fit_the_server(): void
    {
        $big = Size::factory()->create(['memory_mb' => 2048, 'disk_gb' => 20]);
        Droplet::factory()->create(['size_id' => $big->id]);
        Droplet::factory()->create(['size_id' => $big->id]);

        Livewire::test(CreateDroplet::class)
            ->fillForm($this->formData())
            ->call('create')
            ->assertHasFormErrors(['size_id']);
    }

    public function test_a_failed_creation_marks_the_droplet_with_the_error_and_notifies(): void
    {
        $droplet = Droplet::factory()->withKey()->create();
        $this->incus->failNextCall('Failed creating instance: image not found');

        (new ProvisionDroplet($droplet))->handle($this->incus);

        $droplet->refresh();
        $this->assertSame(DropletStatus::Error, $droplet->status);
        $this->assertSame('Failed creating instance: image not found', $droplet->last_error);
        $this->assertDatabaseCount('notifications', 1);
    }

    public function test_power_actions_go_through_the_queue_and_block_other_actions(): void
    {
        $droplet = $this->runningDroplet();
        Queue::fake();

        Livewire::test(ListDroplets::class)
            ->assertActionVisible(TestAction::make('stop')->table($droplet))
            ->assertActionHidden(TestAction::make('start')->table($droplet))
            ->callAction(TestAction::make('restart')->table($droplet));

        $this->assertSame(DropletTask::Restart, $droplet->fresh()->pending_action);
        Queue::assertPushed(ChangeDropletPower::class, fn ($job) => $job->action === PowerAction::Restart);

        Livewire::test(ListDroplets::class)
            ->assertActionHidden(TestAction::make('stop')->table($droplet))
            ->assertActionHidden(TestAction::make('destroy')->table($droplet));
    }

    public function test_stop_and_start_update_status_and_ip(): void
    {
        $droplet = $this->runningDroplet();

        Livewire::test(ViewDroplet::class, ['record' => $droplet->id])
            ->callAction('stop', ['force' => false]);

        $droplet->refresh();
        $this->assertSame(DropletStatus::Stopped, $droplet->status);
        $this->assertNull($droplet->ipv4);
        $this->assertNull($droplet->pending_action);

        Livewire::test(ViewDroplet::class, ['record' => $droplet->id])
            ->callAction('start');

        $this->assertSame(DropletStatus::Running, $droplet->fresh()->status);
        $this->assertSame('10.98.0.10', $droplet->fresh()->ipv4);
    }

    public function test_deleting_requires_typing_the_name_and_removes_the_instance(): void
    {
        $droplet = $this->runningDroplet();

        Livewire::test(ViewDroplet::class, ['record' => $droplet->id])
            ->callAction('destroy', ['confirmation' => 'outro-nome'])
            ->assertHasActionErrors(['confirmation']);

        $this->assertModelExists($droplet);

        Livewire::test(ViewDroplet::class, ['record' => $droplet->id])
            ->callAction('destroy', ['confirmation' => 'web-1'])
            ->assertRedirect('/admin/droplets');

        $this->assertModelMissing($droplet);
        $this->assertArrayNotHasKey('web-1', $this->incus->instances());
    }

    public function test_deleting_a_droplet_missing_in_incus_just_removes_the_record(): void
    {
        $droplet = Droplet::factory()->status(DropletStatus::Error)->create();

        Livewire::test(ListDroplets::class)
            ->callAction(TestAction::make('destroy')->table($droplet), ['confirmation' => $droplet->name]);

        $this->assertModelMissing($droplet);
    }

    public function test_sync_command_reads_state_from_incus(): void
    {
        $running = $this->runningDroplet('web-1');
        $vanished = $this->runningDroplet('web-2');
        $this->incus->changePower('web-1', PowerAction::Stop);
        $this->incus->changePower('web-2', PowerAction::Stop);
        $this->incus->deleteInstance('web-2');

        $this->artisan('doca:sincronizar')->assertSuccessful();

        $this->assertSame(DropletStatus::Stopped, $running->fresh()->status);
        $this->assertNull($running->fresh()->ipv4);
        $this->assertSame(DropletStatus::Error, $vanished->fresh()->status);
        $this->assertSame('A instância não existe mais no Incus.', $vanished->fresh()->last_error);
    }

    public function test_protect_command_applies_limits_to_existing_droplets(): void
    {
        $droplet = $this->runningDroplet('web-1');
        $instances = $this->incus->instances();
        unset($instances['web-1']['protected']);
        cache()->forever('doca:fake-incus', $instances);

        $this->artisan('doca:proteger')->expectsOutput('ok: web-1')->assertSuccessful();

        $this->assertTrue($this->incus->instances()[$droplet->name]['protected']);
    }

    public function test_protect_command_reports_droplets_missing_from_incus(): void
    {
        Droplet::factory()->create(['name' => 'sumiu', 'status' => DropletStatus::Error]);

        $this->artisan('doca:proteger')->assertFailed();
    }

    public function test_a_droplet_in_error_offers_every_power_action_with_force_preselected(): void
    {
        $droplet = $this->runningDroplet();
        $droplet->update(['status' => DropletStatus::Error, 'last_error' => 'Failed shutting down instance']);
        Queue::fake();

        Livewire::test(ViewDroplet::class, ['record' => $droplet->id])
            ->assertActionVisible('start')
            ->assertActionVisible('stop')
            ->assertActionVisible('restart')
            ->mountAction('restart')
            ->assertSchemaStateSet(['force' => true], 'mountedActionSchema0')
            ->callMountedAction();

        Queue::assertPushed(ChangeDropletPower::class, fn ($job) => $job->action === PowerAction::Restart && $job->force);
    }

    public function test_force_restart_brings_a_droplet_back_from_error(): void
    {
        $droplet = $this->runningDroplet();
        $droplet->update(['status' => DropletStatus::Error, 'last_error' => 'Failed shutting down instance']);

        Livewire::test(ViewDroplet::class, ['record' => $droplet->id])
            ->callAction('restart', ['force' => true]);

        $droplet->refresh();
        $this->assertSame(DropletStatus::Running, $droplet->status);
        $this->assertNull($droplet->last_error);
    }

    public function test_a_failed_graceful_stop_suggests_forcing(): void
    {
        $droplet = $this->runningDroplet();
        $this->incus->failNextCall('Failed shutting down instance, status is "Running": context deadline exceeded');

        (new ChangeDropletPower($droplet, PowerAction::Stop))->handle($this->incus);

        $this->assertSame(DropletStatus::Error, $droplet->fresh()->status);
        $this->assertStringContainsString('tente de novo com a opção Forçar', $droplet->fresh()->last_error);
    }

    public function test_upgrade_stops_resizes_grows_the_disk_and_starts_again(): void
    {
        $droplet = $this->runningDroplet();
        $bigger = Size::factory()->create(['name' => 'Grande', 'vcpus' => 4, 'memory_mb' => 2048, 'disk_gb' => 40]);

        Livewire::test(ViewDroplet::class, ['record' => $droplet->id])
            ->callAction('resize', ['size_id' => $bigger->id, 'grow_disk' => true])
            ->assertHasNoFormErrors();

        $droplet->refresh();
        $this->assertSame(DropletStatus::Running, $droplet->status);
        $this->assertSame($bigger->id, $droplet->size_id);
        $this->assertSame(40, $droplet->disk_gb);
        $spec = $this->incus->instances()['web-1']['spec'];
        $this->assertSame([4, 2048, 40], [$spec['vcpus'], $spec['memory_mb'], $spec['disk_gb']]);
    }

    public function test_upgrade_without_growing_the_disk_keeps_it(): void
    {
        $droplet = $this->runningDroplet();
        $bigger = Size::factory()->create(['vcpus' => 4, 'memory_mb' => 2048, 'disk_gb' => 40]);

        Livewire::test(ViewDroplet::class, ['record' => $droplet->id])
            ->callAction('resize', ['size_id' => $bigger->id, 'grow_disk' => false]);

        $this->assertSame(20, $droplet->fresh()->disk_gb);
        $this->assertSame(20, $this->incus->instances()['web-1']['spec']['disk_gb']);
        $this->assertSame(4, $this->incus->instances()['web-1']['spec']['vcpus']);
    }

    public function test_downgrade_reduces_cpu_and_memory_but_never_the_disk(): void
    {
        $droplet = $this->runningDroplet();
        $droplet->update(['status' => DropletStatus::Stopped]);
        $this->incus->changePower('web-1', PowerAction::Stop);
        $smaller = Size::factory()->create(['vcpus' => 1, 'memory_mb' => 512, 'disk_gb' => 10]);

        Livewire::test(ViewDroplet::class, ['record' => $droplet->id])
            ->callAction('resize', ['size_id' => $smaller->id]);

        $droplet->refresh();
        $this->assertSame(DropletStatus::Stopped, $droplet->status);
        $this->assertSame($smaller->id, $droplet->size_id);
        $this->assertSame(20, $droplet->disk_gb);
        $this->assertStringContainsString('20 GB disco', $droplet->sizeSummary());
        $spec = $this->incus->instances()['web-1']['spec'];
        $this->assertSame([1, 512, 20], [$spec['vcpus'], $spec['memory_mb'], $spec['disk_gb']]);
    }

    public function test_resize_refuses_a_size_that_does_not_fit_the_server(): void
    {
        $droplet = $this->runningDroplet();
        $huge = Size::factory()->create(['vcpus' => 2, 'memory_mb' => 8192, 'disk_gb' => 20]);

        Livewire::test(ViewDroplet::class, ['record' => $droplet->id])
            ->callAction('resize', ['size_id' => $huge->id])
            ->assertHasFormErrors(['size_id']);

        $this->assertNull($droplet->fresh()->pending_action);
    }

    public function test_resize_capacity_discounts_what_the_droplet_already_uses(): void
    {
        // 4096 MB de capacidade: o droplet usa 1024; ir para 4096 cabe porque
        // os 1024 dele são liberados na troca.
        $droplet = $this->runningDroplet();
        $max = Size::factory()->create(['vcpus' => 2, 'memory_mb' => 4096, 'disk_gb' => 20]);

        $this->assertNull(Droplet::capacityProblemFor($max, $droplet->fresh(), 20));
        $this->assertNotNull(Droplet::capacityProblemFor($max));
    }

    public function test_resize_is_hidden_while_busy_or_in_error(): void
    {
        $droplet = $this->runningDroplet();

        $droplet->update(['pending_action' => DropletTask::Restart]);
        Livewire::test(ViewDroplet::class, ['record' => $droplet->id])->assertActionHidden('resize');

        $droplet->update(['pending_action' => null, 'status' => DropletStatus::Error]);
        Livewire::test(ViewDroplet::class, ['record' => $droplet->id])->assertActionHidden('resize');
    }
}
