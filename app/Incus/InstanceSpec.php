<?php

namespace App\Incus;

/**
 * O que é preciso para criar uma instância no Incus.
 */
final readonly class InstanceSpec
{
    public function __construct(
        public string $name,
        public InstanceType $type,
        public string $imageAlias,
        public int $vcpus,
        public int $memoryMb,
        public int $diskGb,
        public string $cloudInitUserData,
    ) {}
}
