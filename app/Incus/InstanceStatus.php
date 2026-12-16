<?php

namespace App\Incus;

enum InstanceStatus: string
{
    case Running = 'Running';
    case Stopped = 'Stopped';
    case Other = 'Other';

    public static function fromIncus(string $status): self
    {
        return self::tryFrom($status) ?? self::Other;
    }
}
