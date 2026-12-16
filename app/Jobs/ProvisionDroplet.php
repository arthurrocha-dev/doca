<?php

namespace App\Jobs;

use App\Incus\IncusClient;
use App\Incus\PowerAction;
use Filament\Notifications\Notification;

/**
 * Cria a instância no Incus (imagem, limites, cloud-init) e liga.
 */
class ProvisionDroplet extends DropletJob
{
    protected function perform(IncusClient $incus): void
    {
        $this->droplet->loadMissing(['image', 'size', 'sshKeys']);

        $incus->createInstance($this->droplet->toInstanceSpec());
        $incus->changePower($this->droplet->name, PowerAction::Start);
        $this->syncState($incus, waitForIp: true);

        $this->droplet->update(['provisioned_at' => now()]);

        $this->notify(
            Notification::make()
                ->success()
                ->title("Droplet {$this->droplet->name} pronto")
                ->body($this->droplet->ipv4 ? "IP interno: {$this->droplet->ipv4}" : 'Ainda sem IP; ele aparece na lista em instantes.'),
        );
    }

    protected function failureTitle(): string
    {
        return 'Falha ao criar o droplet';
    }
}
