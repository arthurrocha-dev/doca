<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum SnapshotStatus: string implements HasColor, HasLabel
{
    case Creating = 'creating';
    case Ready = 'ready';
    case Error = 'error';

    public function getLabel(): string
    {
        return match ($this) {
            self::Creating => 'Criando',
            self::Ready => 'Pronto',
            self::Error => 'Erro',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Creating => 'warning',
            self::Ready => 'success',
            self::Error => 'danger',
        };
    }
}
