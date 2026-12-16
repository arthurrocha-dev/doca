<?php

namespace App\Filament\Resources\Droplets\Pages;

use App\Enums\DropletStatus;
use App\Filament\Resources\Droplets\DropletResource;
use App\Jobs\ProvisionDroplet;
use Filament\Resources\Pages\CreateRecord;

class CreateDroplet extends CreateRecord
{
    protected static string $resource = DropletResource::class;

    protected static bool $canCreateAnother = false;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return [...$data, 'status' => DropletStatus::Provisioning];
    }

    protected function afterCreate(): void
    {
        ProvisionDroplet::dispatch($this->getRecord());
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Droplet na fila de criação';
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}
