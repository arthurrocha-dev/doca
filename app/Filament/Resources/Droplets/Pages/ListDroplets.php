<?php

namespace App\Filament\Resources\Droplets\Pages;

use App\Filament\Resources\Droplets\DropletResource;
use App\Models\Droplet;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;

class ListDroplets extends ListRecords
{
    protected static string $resource = DropletResource::class;

    public function getSubheading(): string|Htmlable|null
    {
        $allocated = Droplet::allocated();

        return sprintf(
            'Reservado: %d de %d MB de RAM · %d de %d GB de disco',
            $allocated['memory_mb'],
            config('doca.capacity.memory_mb'),
            $allocated['disk_gb'],
            config('doca.capacity.disk_gb'),
        );
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Criar droplet'),
        ];
    }
}
