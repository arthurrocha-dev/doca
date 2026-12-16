<?php

namespace App\Jobs;

use App\Enums\DropletStatus;
use App\Incus\IncusClient;
use App\Incus\IncusException;
use App\Incus\InstanceState;
use App\Incus\InstanceStatus;
use App\Models\Droplet;
use App\Models\User;
use Filament\Notifications\Notification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Sleep;
use Throwable;

/**
 * Base das operações de droplet: roda na fila, uma tentativa só (operações
 * de infraestrutura não são repetidas às cegas) e registra o erro no droplet.
 */
abstract class DropletJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 900;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public Droplet $droplet) {}

    abstract protected function perform(IncusClient $incus): void;

    abstract protected function failureTitle(): string;

    public function handle(IncusClient $incus): void
    {
        try {
            $this->perform($incus);
        } catch (IncusException $exception) {
            $this->markFailed($exception->getMessage());
        }
    }

    public function failed(?Throwable $exception): void
    {
        $this->markFailed($exception?->getMessage() ?? 'Falha desconhecida.');
    }

    protected function markFailed(string $message): void
    {
        $droplet = $this->droplet->fresh();

        if ($droplet === null) {
            return;
        }

        $droplet->update([...$this->failureChanges(), 'pending_action' => null, 'last_error' => $message]);

        $this->notify(
            Notification::make()
                ->danger()
                ->title($this->failureTitle().": {$droplet->name}")
                ->body($message),
        );
    }

    /**
     * O que muda no droplet quando a operação falha. Por padrão ele fica em
     * erro; operações que não afetam a máquina (snapshots) mantêm o status.
     *
     * @return array<string, mixed>
     */
    protected function failureChanges(): array
    {
        return ['status' => DropletStatus::Error];
    }

    protected function notify(Notification $notification): void
    {
        $notification->sendToDatabase(User::all());
    }

    /**
     * Lê o estado no Incus e grava no droplet. Se ele acabou de ligar, espera
     * um pouco pelo IP do DHCP da bridge.
     */
    protected function syncState(IncusClient $incus, bool $waitForIp = false): void
    {
        $state = $incus->instanceState($this->droplet->name);
        $deadline = now()->addSeconds((int) config('doca.incus.ip_wait_seconds'));

        while ($waitForIp && $this->needsIp($state) && now()->lt($deadline)) {
            Sleep::for(2)->seconds();
            $state = $incus->instanceState($this->droplet->name);
        }

        if ($state === null) {
            throw IncusException::notFound("instância {$this->droplet->name}");
        }

        $this->droplet->update([
            'status' => DropletStatus::fromInstance($state->status),
            'ipv4' => $state->ipv4,
            'pending_action' => null,
            'last_error' => null,
        ]);
    }

    private function needsIp(?InstanceState $state): bool
    {
        return $state !== null && $state->status === InstanceStatus::Running && $state->ipv4 === null;
    }
}
