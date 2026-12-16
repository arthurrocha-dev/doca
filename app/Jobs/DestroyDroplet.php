<?php

namespace App\Jobs;

use App\Incus\IncusClient;
use App\Incus\InstanceStatus;
use App\Incus\PowerAction;
use Filament\Notifications\Notification;

/**
 * Desliga (à força) e apaga a instância e os snapshots dela no Incus; depois
 * remove o registro. Se a instância já não existe, só remove o registro.
 */
class DestroyDroplet extends DropletJob
{
    protected function perform(IncusClient $incus): void
    {
        $name = $this->droplet->name;
        $state = $incus->instanceState($name);

        if ($state !== null) {
            if ($state->status !== InstanceStatus::Stopped) {
                $incus->changePower($name, PowerAction::Stop, force: true);
            }

            $incus->deleteInstance($name);
        }

        $this->droplet->delete();

        $this->notify(Notification::make()->success()->title("Droplet {$name} excluído"));
    }

    protected function failureTitle(): string
    {
        return 'Falha ao excluir o droplet';
    }
}
