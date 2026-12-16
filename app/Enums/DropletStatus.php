<?php

namespace App\Enums;

use App\Incus\InstanceStatus;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

enum DropletStatus: string implements HasColor, HasIcon, HasLabel
{
    case Provisioning = 'provisioning';
    case Running = 'running';
    case Stopped = 'stopped';
    case Error = 'error';
    case Deleting = 'deleting';

    public static function fromInstance(InstanceStatus $status): self
    {
        return match ($status) {
            InstanceStatus::Running => self::Running,
            InstanceStatus::Stopped => self::Stopped,
            InstanceStatus::Other => self::Error,
        };
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Provisioning => 'Criando',
            self::Running => 'Ligado',
            self::Stopped => 'Desligado',
            self::Error => 'Erro',
            self::Deleting => 'Excluindo',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Provisioning, self::Deleting => 'warning',
            self::Running => 'success',
            self::Stopped => 'gray',
            self::Error => 'danger',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Provisioning, self::Deleting => Heroicon::OutlinedArrowPath,
            self::Running => Heroicon::OutlinedCheckCircle,
            self::Stopped => Heroicon::OutlinedStopCircle,
            self::Error => Heroicon::OutlinedExclamationTriangle,
        };
    }
}
