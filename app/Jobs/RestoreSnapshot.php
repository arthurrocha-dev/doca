<?php

namespace App\Jobs;

use App\Incus\IncusClient;
use App\Incus\InstanceStatus;
use App\Incus\PowerAction;
use Filament\Notifications\Notification;

/**
 * Volta o disco ao snapshot. Desliga antes (a restauração de uma VM ligada
 * é recusada pelo Incus) e religa se o droplet estava ligado.
 */
class RestoreSnapshot extends SnapshotJob
{
    protected function perform(IncusClient $incus): void
    {
        $name = $this->droplet->name;
        $wasRunning = $incus->instanceState($name)?->status === InstanceStatus::Running;

        if ($wasRunning) {
            $incus->changePower($name, PowerAction::Stop);
        }

        $incus->restoreSnapshot($name, $this->snapshot->name);

        if ($wasRunning) {
            $incus->changePower($name, PowerAction::Start);
        }

        $this->syncState($incus, waitForIp: $wasRunning);

        $this->notify(Notification::make()->success()->title("{$name} restaurado para {$this->snapshot->name}"));
    }

    protected function failureTitle(): string
    {
        return 'Falha ao restaurar o snapshot';
    }
}
