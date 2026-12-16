<?php

namespace App\Jobs;

use App\Incus\IncusClient;
use App\Incus\InstanceStatus;
use App\Incus\PowerAction;
use App\Models\Droplet;
use App\Models\Size;
use Filament\Notifications\Notification;

/**
 * Troca o tamanho do droplet: desliga se estiver ligado, muda CPU e memória
 * (e aumenta o disco, se pedido) e liga de novo.
 */
class ResizeDroplet extends DropletJob
{
    public function __construct(Droplet $droplet, public Size $size, public bool $growDisk)
    {
        parent::__construct($droplet);
    }

    protected function perform(IncusClient $incus): void
    {
        $name = $this->droplet->name;
        $wasRunning = $incus->instanceState($name)?->status === InstanceStatus::Running;
        $diskGb = $this->growDisk && $this->size->disk_gb > $this->droplet->disk_gb ? $this->size->disk_gb : null;

        if ($wasRunning) {
            $incus->changePower($name, PowerAction::Stop);
        }

        $incus->resizeInstance($name, $this->size->vcpus, $this->size->memory_mb, $diskGb);
        $this->droplet->update(['size_id' => $this->size->id, 'disk_gb' => $diskGb ?? $this->droplet->disk_gb]);

        if ($wasRunning) {
            $incus->changePower($name, PowerAction::Start);
        }

        $this->syncState($incus, waitForIp: $wasRunning);

        $this->notify(Notification::make()->success()->title("{$name} agora é {$this->size->name}")->body($this->droplet->fresh()->sizeSummary()));
    }

    protected function failureTitle(): string
    {
        return 'Falha ao redimensionar o droplet';
    }
}
