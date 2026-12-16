<?php

use App\Enums\DropletStatus;
use App\Incus\IncusClient;
use App\Incus\IncusException;
use App\Models\Droplet;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('doca:sincronizar', function (IncusClient $incus): int {
    $droplets = Droplet::query()
        ->whereNull('pending_action')
        ->whereIn('status', [DropletStatus::Running, DropletStatus::Stopped, DropletStatus::Error])
        ->get();

    foreach ($droplets as $droplet) {
        try {
            $state = $incus->instanceState($droplet->name);
        } catch (IncusException $exception) {
            $this->error($exception->getMessage());

            return 1;
        }

        if ($state === null) {
            $droplet->update(['status' => DropletStatus::Error, 'ipv4' => null, 'last_error' => 'A instância não existe mais no Incus.']);

            continue;
        }

        $status = DropletStatus::fromInstance($state->status);
        $changes = ['status' => $status, 'ipv4' => $state->ipv4];

        if ($status !== DropletStatus::Error) {
            $changes['last_error'] = null;
        }

        $droplet->update($changes);
    }

    $this->info("{$droplets->count()} droplet(s) sincronizado(s).");

    return 0;
})->purpose('Atualiza status e IP dos droplets a partir do Incus');

Schedule::command('doca:sincronizar')->everyMinute()->withoutOverlapping();
