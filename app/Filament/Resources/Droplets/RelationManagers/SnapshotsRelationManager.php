<?php

namespace App\Filament\Resources\Droplets\RelationManagers;

use App\Enums\DropletTask;
use App\Enums\SnapshotStatus;
use App\Jobs\CreateSnapshot;
use App\Jobs\DeleteSnapshot;
use App\Jobs\RestoreSnapshot;
use App\Models\Droplet;
use App\Models\Snapshot;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Validation\Rule;

class SnapshotsRelationManager extends RelationManager
{
    protected static string $relationship = 'snapshots';

    protected static ?string $title = 'Snapshots';

    protected static ?string $modelLabel = 'snapshot';

    protected static ?string $pluralModelLabel = 'snapshots';

    public function isReadOnly(): bool
    {
        return false;
    }

    private function droplet(): Droplet
    {
        /** @var Droplet */
        return $this->getOwnerRecord()->refresh();
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->defaultSort('created_at', 'desc')
            ->poll('5s')
            ->columns([
                TextColumn::make('name')
                    ->label('Nome')
                    ->fontFamily('mono'),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge(),
                TextColumn::make('created_at')
                    ->label('Tirado em')
                    ->dateTime('d/m/Y H:i')
                    ->description(fn (Snapshot $record): string => $record->created_at->diffForHumans()),
            ])
            ->headerActions([
                Action::make('take')
                    ->label('Tirar snapshot')
                    ->icon(Heroicon::OutlinedCamera)
                    ->visible(fn (): bool => $this->droplet()->canManageSnapshots())
                    ->schema([
                        TextInput::make('name')
                            ->label('Nome')
                            ->default(fn (): string => Snapshot::defaultName())
                            ->required()
                            ->maxLength(63)
                            ->regex(Snapshot::NAME_PATTERN)
                            ->rule(fn (): mixed => Rule::unique('snapshots', 'name')->where('droplet_id', $this->getOwnerRecord()->getKey()))
                            ->validationMessages([
                                'regex' => 'Use letras minúsculas, números e "-".',
                                'unique' => 'Já existe um snapshot com esse nome.',
                            ]),
                    ])
                    ->action(function (array $data): void {
                        $droplet = $this->droplet();
                        $snapshot = $droplet->snapshots()->create(['name' => $data['name'], 'status' => SnapshotStatus::Creating]);
                        $droplet->update(['pending_action' => DropletTask::Snapshot]);

                        CreateSnapshot::dispatch($droplet, $snapshot);
                        Notification::make()->info()->title("Tirando o snapshot {$snapshot->name}…")->send();
                    }),
            ])
            ->recordActions([
                Action::make('restore')
                    ->label('Restaurar')
                    ->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->color('warning')
                    ->visible(fn (Snapshot $record): bool => $record->status === SnapshotStatus::Ready && $this->droplet()->canManageSnapshots())
                    ->requiresConfirmation()
                    ->modalHeading(fn (Snapshot $record): string => "Restaurar {$record->name}?")
                    ->modalDescription('O disco volta ao estado do snapshot e tudo o que mudou depois dele se perde. Se o droplet estiver ligado, ele é desligado e religado.')
                    ->modalSubmitActionLabel('Restaurar')
                    ->action(function (Snapshot $record): void {
                        $droplet = $this->droplet();
                        $droplet->update(['pending_action' => DropletTask::Restore]);

                        RestoreSnapshot::dispatch($droplet, $record);
                        Notification::make()->info()->title("Restaurando {$record->name}…")->send();
                    }),
                Action::make('delete')
                    ->label('Excluir')
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->visible(fn (Snapshot $record): bool => $record->status !== SnapshotStatus::Creating && $this->droplet()->canManageSnapshots())
                    ->requiresConfirmation()
                    ->modalHeading(fn (Snapshot $record): string => "Excluir o snapshot {$record->name}?")
                    ->action(function (Snapshot $record): void {
                        $droplet = $this->droplet();
                        $droplet->update(['pending_action' => DropletTask::DeleteSnapshot]);

                        DeleteSnapshot::dispatch($droplet, $record);
                        Notification::make()->info()->title("Excluindo o snapshot {$record->name}…")->send();
                    }),
            ])
            ->emptyStateHeading('Nenhum snapshot')
            ->emptyStateDescription('Tire um antes de mudanças arriscadas: dá para voltar o disco a ele depois.');
    }
}
