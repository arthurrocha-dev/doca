<?php

namespace App\Incus;

use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasLabel;

enum InstanceType: string implements HasDescription, HasLabel
{
    case Container = 'container';
    case VirtualMachine = 'virtual-machine';

    public function getLabel(): string
    {
        return match ($this) {
            self::Container => 'Container',
            self::VirtualMachine => 'Máquina virtual',
        };
    }

    public function getDescription(): string
    {
        return match ($this) {
            self::Container => 'Leve e rápido; divide o kernel com o servidor.',
            self::VirtualMachine => 'Kernel próprio (KVM); isolamento mais forte, consome mais RAM.',
        };
    }
}
