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
     * Muda CPU, memória e, se informado, aumenta o disco. A instância deve
     * estar desligada. O disco nunca diminui.
     */
    public function resizeInstance(string $instance, int $vcpus, int $memoryMb, ?int $diskGb = null): void;

    /**
     * Aplica (ou reaplica) os limites de proteção do servidor numa instância
     * que já existe. Vale na hora, sem reiniciar.
     */
    public function applyProtection(string $instance, InstanceType $type): void;

    /**
     * Estado da instância, ou null se ela não existe no Incus.
     */
    public function instanceState(string $instance): ?InstanceState;

    public function createSnapshot(string $instance, string $snapshot): void;

    public function restoreSnapshot(string $instance, string $snapshot): void;

    public function deleteSnapshot(string $instance, string $snapshot): void;
}
