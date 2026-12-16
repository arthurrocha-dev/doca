<?php

namespace App\Jobs;

use App\Incus\IncusClient;
use App\Incus\PowerAction;
use App\Models\Droplet;

class ChangeDropletPower extends DropletJob
{
    public function __construct(Droplet $droplet, public PowerAction $action, public bool $force = false)
    {
        parent::__construct($droplet);
    }

    protected function perform(IncusClient $incus): void
    {
        $incus->changePower($this->droplet->name, $this->action, $this->force);
        $this->syncState($incus, waitForIp: $this->action !== PowerAction::Stop);
    }

    protected function markFailed(string $message): void
    {
        if (! $this->force && $this->action !== PowerAction::Start) {
            $message .= ' Se o sistema travou (ex.: sem memória), tente de novo com a opção Forçar.';
        }

        parent::markFailed($message);
    }

    protected function failureTitle(): string
    {
        return "Falha ao {$this->verb()} o droplet";
    }

    private function verb(): string
    {
        return match ($this->action) {
            PowerAction::Start => 'ligar',
            PowerAction::Stop => 'desligar',
            PowerAction::Restart => 'reiniciar',
        };
    }
}
