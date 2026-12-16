<?php

namespace App\Filament\Resources\Droplets\Pages;

use App\Filament\Resources\Droplets\DropletActions;
use App\Filament\Resources\Droplets\DropletResource;
use Filament\Resources\Pages\ViewRecord;

class ViewDroplet extends ViewRecord
{
    protected static string $resource = DropletResource::class;

    protected function getHeaderActions(): array
    {
        return DropletActions::all();
    }
}
