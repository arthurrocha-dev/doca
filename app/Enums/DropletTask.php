<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Operação em andamento num droplet. Enquanto houver uma, as outras ações
 * ficam bloqueadas para não disparar duas operações ao mesmo tempo no Incus.
 */
enum DropletTask: string implements HasLabel
{
    case Start = 'start';
    case Stop = 'stop';
    case Restart = 'restart';
    case Snapshot = 'snapshot';
    case Restore = 'restore';
    case DeleteSnapshot = 'delete-snapshot';
    case Resize = 'resize';

    public function getLabel(): string
    {
        return match ($this) {
            self::Start => 'Ligando…',
            self::Stop => 'Desligando…',
            self::Restart => 'Reiniciando…',
            self::Snapshot => 'Tirando snapshot…',
            self::Restore => 'Restaurando snapshot…',
            self::DeleteSnapshot => 'Excluindo snapshot…',
            self::Resize => 'Redimensionando…',
        };
    }
}
