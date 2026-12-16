<?php

namespace App\Incus;

/**
 * Estado atual de uma instância: se está ligada e o IPv4 na rede interna.
 */
final readonly class InstanceState
{
    public function __construct(
        public InstanceStatus $status,
        public ?string $ipv4 = null,
    ) {}
}
