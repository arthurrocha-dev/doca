<?php

namespace App\Filament\Resources\SshKeys\Pages;

use App\Filament\Resources\SshKeys\SshKeyResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageSshKeys extends ManageRecords
{
    protected static string $resource = SshKeyResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
