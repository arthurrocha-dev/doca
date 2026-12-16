<?php

namespace App\Jobs;

use App\Incus\IncusClient;
use App\Incus\IncusException;

class DeleteSnapshot extends SnapshotJob
{
    protected function perform(IncusClient $incus): void
    {
        try {
            $incus->deleteSnapshot($this->droplet->name, $this->snapshot->name);
        } catch (IncusException $exception) {
            // Já não existe no Incus: basta apagar o registro.
            if ($exception->getCode() !== 404) {
                throw $exception;
            }
        }

        $this->snapshot->delete();
        $this->droplet->update(['pending_action' => null, 'last_error' => null]);
    }

    protected function failureTitle(): string
    {
        return 'Falha ao excluir o snapshot';
    }
}
