<?php

namespace App\Jobs;

use App\Models\Droplet;
use App\Models\Snapshot;

/**
 * Base das operações de snapshot: uma falha não deixa o droplet em erro,
 * só registra a mensagem.
 */
abstract class SnapshotJob extends DropletJob
{
    public function __construct(Droplet $droplet, public Snapshot $snapshot)
    {
        parent::__construct($droplet);
    }

    protected function failureChanges(): array
    {
        return [];
    }
}
