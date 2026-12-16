<?php

namespace App\Jobs;

use App\Enums\SnapshotStatus;
use App\Incus\IncusClient;

class CreateSnapshot extends SnapshotJob
{
    protected function perform(IncusClient $incus): void
    {
        $incus->createSnapshot($this->droplet->name, $this->snapshot->name);

        $this->snapshot->update(['status' => SnapshotStatus::Ready]);
        $this->droplet->update(['pending_action' => null, 'last_error' => null]);
    }

    protected function markFailed(string $message): void
    {
        $this->snapshot->fresh()?->update(['status' => SnapshotStatus::Error]);

        parent::markFailed($message);
    }

    protected function failureTitle(): string
    {
        return 'Falha ao tirar o snapshot';
    }
}
