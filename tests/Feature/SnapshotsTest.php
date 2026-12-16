<?php

namespace Tests\Feature;

use App\Enums\DropletStatus;
use App\Enums\DropletTask;
use App\Enums\SnapshotStatus;
use App\Filament\Resources\Droplets\Pages\ViewDroplet;
use App\Filament\Resources\Droplets\RelationManagers\SnapshotsRelationManager;
use App\Incus\FakeIncusClient;
use App\Incus\IncusClient;
use App\Incus\PowerAction;
use App\Jobs\CreateSnapshot;
use App\Jobs\ProvisionDroplet;
use App\Models\Droplet;
use App\Models\Snapshot;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class SnapshotsTest extends TestCase
{
    use RefreshDatabase;

    private FakeIncusClient $incus;

    private Droplet $droplet;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs($this->owner());
        $this->incus = app(IncusClient::class);

        $droplet = Droplet::factory()->withKey()->create(['name' => 'web-1']);
        (new ProvisionDroplet($droplet))->handle($this->incus);
        $this->droplet = $droplet->fresh();
    }

    private function manager(): mixed
    {
        return Livewire::test(SnapshotsRelationManager::class, [
            'ownerRecord' => $this->droplet,
            'pageClass' => ViewDroplet::class,
        ]);
    }

    public function test_view_page_lists_snapshots(): void
    {
        Snapshot::factory()->for($this->droplet)->create(['name' => 'antes-do-upgrade']);

        $this->get("/admin/droplets/{$this->droplet->id}")->assertOk();
        $this->manager()->assertSee('antes-do-upgrade');
    }

    public function test_takes_a_snapshot(): void
    {
        $this->manager()
            ->callAction(TestAction::make('take')->table(), ['name' => 'antes-do-upgrade'])
            ->assertHasNoActionErrors();

        $snapshot = $this->droplet->snapshots()->sole();
        $this->assertSame(SnapshotStatus::Ready, $snapshot->status);
        $this->assertSame(['antes-do-upgrade'], $this->incus->instances()['web-1']['snapshots']);
        $this->assertNull($this->droplet->fresh()->pending_action);
    }

    public function test_snapshot_names_are_validated_and_unique_per_droplet(): void
    {
        Snapshot::factory()->for($this->droplet)->create(['name' => 'repetido']);

        $this->manager()
            ->callAction(TestAction::make('take')->table(), ['name' => 'repetido'])
            ->assertHasActionErrors(['name']);

        $this->manager()
            ->callAction(TestAction::make('take')->table(), ['name' => 'Com Espaço'])
            ->assertHasActionErrors(['name']);
    }

    public function test_snapshot_actions_are_blocked_while_the_droplet_is_busy(): void
    {
        $this->droplet->update(['pending_action' => DropletTask::Restart]);
        $snapshot = Snapshot::factory()->for($this->droplet)->create();

        $this->manager()
            ->assertActionHidden(TestAction::make('take')->table())
            ->assertActionHidden(TestAction::make('restore')->table($snapshot));
    }

    public function test_taking_a_snapshot_marks_the_droplet_busy_until_the_job_runs(): void
    {
        Queue::fake();

        $this->manager()->callAction(TestAction::make('take')->table(), ['name' => 's1']);

        $this->assertSame(DropletTask::Snapshot, $this->droplet->fresh()->pending_action);
        $this->assertSame(SnapshotStatus::Creating, $this->droplet->snapshots()->sole()->status);
        Queue::assertPushed(CreateSnapshot::class);
    }

    public function test_restores_a_running_droplet_and_turns_it_back_on(): void
    {
        $this->incus->createSnapshot('web-1', 's1');
        $snapshot = Snapshot::factory()->for($this->droplet)->create(['name' => 's1']);

        $this->manager()->callAction(TestAction::make('restore')->table($snapshot));

        $droplet = $this->droplet->fresh();
        $this->assertSame(DropletStatus::Running, $droplet->status);
        $this->assertNull($droplet->pending_action);
        $this->assertNotNull($droplet->ipv4);
    }

    public function test_deletes_a_snapshot_even_if_it_is_already_gone_from_incus(): void
    {
        $this->incus->createSnapshot('web-1', 's1');
        $kept = Snapshot::factory()->for($this->droplet)->create(['name' => 's1']);
        $orphan = Snapshot::factory()->for($this->droplet)->create(['name' => 'sumiu']);

        $this->manager()->callAction(TestAction::make('delete')->table($kept));
        $this->manager()->callAction(TestAction::make('delete')->table($orphan));

        $this->assertSame(0, $this->droplet->snapshots()->count());
        $this->assertSame([], $this->incus->instances()['web-1']['snapshots']);
    }

    public function test_a_failed_snapshot_keeps_the_droplet_running(): void
    {
        $this->incus->failNextCall('Snapshot failed: disk full');

        $this->manager()->callAction(TestAction::make('take')->table(), ['name' => 's1']);

        $droplet = $this->droplet->fresh();
        $this->assertSame(DropletStatus::Running, $droplet->status);
        $this->assertSame('Snapshot failed: disk full', $droplet->last_error);
        $this->assertNull($droplet->pending_action);
        $this->assertSame(SnapshotStatus::Error, $droplet->snapshots()->sole()->status);
    }

    public function test_deleting_the_droplet_removes_its_snapshots(): void
    {
        Snapshot::factory()->for($this->droplet)->create();
        $this->incus->changePower('web-1', PowerAction::Stop);

        Livewire::test(ViewDroplet::class, ['record' => $this->droplet->id])
            ->callAction('destroy', ['confirmation' => 'web-1']);

        $this->assertSame(0, Snapshot::query()->count());
    }
}
