<?php

namespace App\Incus;

/**
 * Operações que o painel faz no Incus. Todas esperam a operação terminar e
 * lançam IncusException quando o Incus recusa ou falha.
 */
interface IncusClient
{
    public function createInstance(InstanceSpec $spec): void;

    public function changePower(string $instance, PowerAction $action, bool $force = false): void;

    public function deleteInstance(string $instance): void;

    /**
     * Estado da instância, ou null se ela não existe no Incus.
     */
    public function instanceState(string $instance): ?InstanceState;

    public function createSnapshot(string $instance, string $snapshot): void;

    public function restoreSnapshot(string $instance, string $snapshot): void;

    public function deleteSnapshot(string $instance, string $snapshot): void;
}
