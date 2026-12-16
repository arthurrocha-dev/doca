<?php

namespace App\Incus;

use Filament\Support\Contracts\HasLabel;

enum PowerAction: string implements HasLabel
{
    case Start = 'start';
    case Stop = 'stop';
    case Restart = 'restart';

    public function getLabel(): string
    {
        return match ($this) {
            self::Start => 'Ligar',
            self::Stop => 'Desligar',
            self::Restart => 'Reiniciar',
        };
    }
}
