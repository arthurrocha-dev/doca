<?php

namespace App\Filament\Resources\Droplets;

use App\Enums\DropletStatus;
use App\Enums\DropletTask;
use App\Incus\PowerAction;
use App\Jobs\ChangeDropletPower;
use App\Jobs\DestroyDroplet;
use App\Jobs\ResizeDroplet;
use App\Models\Droplet;
use App\Models\Size;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Livewire\Component;

/**
 * Ações de um droplet, usadas na lista e na tela do droplet.
 */
class DropletActions
{
    /**
     * @return list<Action>
     */
    public static function all(): array
    {
        return [
            self::terminal(),
            self::start(),
            self::stop(),
            self::restart(),
            self::resize(),
            self::destroy(),
        ];
    }

    public static function terminal(): Action
    {
        return Action::make('terminal')
            ->label('Terminal')
            ->icon(Heroicon::OutlinedCommandLine)
            ->color('gray')
            ->visible(fn (Droplet $record): bool => $record->canOpenTerminal())
            ->url(fn (Droplet $record): string => DropletResource::getUrl('terminal', ['record' => $record]));
    }

    public static function start(): Action
    {
        return Action::make('start')
            ->label('Ligar')
            ->icon(Heroicon::OutlinedPlay)
            ->color('success')
            ->visible(fn (Droplet $record): bool => $record->canStart())
            ->action(function (Droplet $record): void {
                $record->update(['pending_action' => DropletTask::Start]);
                ChangeDropletPower::dispatch($record, PowerAction::Start);
                Notification::make()->info()->title("Ligando {$record->name}…")->send();
            });
    }

    public static function stop(): Action
    {
        return Action::make('stop')
            ->label('Desligar')
            ->icon(Heroicon::OutlinedStop)
            ->color('gray')
            ->visible(fn (Droplet $record): bool => $record->canStopOrRestart())
            ->requiresConfirmation()
            ->modalHeading(fn (Droplet $record): string => "Desligar {$record->name}?")
            ->modalDescription('O sistema recebe o sinal de desligamento e tem até 1 minuto para encerrar.')
            ->schema([self::forceToggle()])
            ->action(function (Droplet $record, array $data): void {
                $record->update(['pending_action' => DropletTask::Stop]);
                ChangeDropletPower::dispatch($record, PowerAction::Stop, (bool) ($data['force'] ?? false));
                Notification::make()->info()->title("Desligando {$record->name}…")->send();
            });
    }

    public static function restart(): Action
    {
        return Action::make('restart')
            ->label('Reiniciar')
            ->icon(Heroicon::OutlinedArrowPath)
            ->color('warning')
            ->visible(fn (Droplet $record): bool => $record->canStopOrRestart())
            ->requiresConfirmation()
            ->modalHeading(fn (Droplet $record): string => "Reiniciar {$record->name}?")
            ->modalDescription('O sistema recebe o sinal de reinício e tem até 1 minuto para encerrar.')
            ->schema([self::forceToggle()])
            ->action(function (Droplet $record, array $data): void {
                $record->update(['pending_action' => DropletTask::Restart]);
                ChangeDropletPower::dispatch($record, PowerAction::Restart, (bool) ($data['force'] ?? false));
                Notification::make()->info()->title("Reiniciando {$record->name}…")->send();
            });
    }

    /**
     * Forçar corta a energia sem esperar o sistema: serve quando ele travou
     * (ex.: sem memória) e não responde. Vem marcado quando o droplet está
     * em erro, que é justamente esse caso.
     */
    private static function forceToggle(): Toggle
    {
        return Toggle::make('force')
            ->label('Forçar (como tirar da tomada)')
            ->helperText('Use quando o sistema travou e não responde. O que não foi salvo em disco se perde.')
            ->default(fn (Droplet $record): bool => $record->status === DropletStatus::Error);
    }

    /**
     * Upgrade ou downgrade de CPU e memória. O disco só cresce: num
     * downgrade ele fica como está, e aumentá-lo é opcional e sem volta.
     */
    public static function resize(): Action
    {
        return Action::make('resize')
            ->label('Redimensionar')
            ->icon(Heroicon::OutlinedArrowsPointingOut)
            ->color('gray')
            ->visible(fn (Droplet $record): bool => $record->canBeResized())
            ->modalHeading(fn (Droplet $record): string => "Redimensionar {$record->name}")
            ->modalDescription(fn (Droplet $record): string => "Agora: {$record->size->name} — {$record->sizeSummary()}. "
                .($record->status === DropletStatus::Running ? 'Ele será desligado, redimensionado e ligado de novo (cerca de 1 minuto).' : 'Ele continua desligado.'))
            ->modalSubmitActionLabel('Redimensionar')
            ->schema([
                Radio::make('size_id')
                    ->label('Novo tamanho')
                    ->options(fn (Droplet $record): array => Size::query()->active()->whereKeyNot($record->size_id)->orderBy('memory_mb')->pluck('name', 'id')->all())
                    ->descriptions(fn (Droplet $record): array => Size::query()->active()->whereKeyNot($record->size_id)->get()
                        ->mapWithKeys(fn (Size $size) => [$size->id => $size->summary().($size->disk_gb < $record->disk_gb ? " (o disco continua com {$record->disk_gb} GB)" : '')])
                        ->all())
                    ->required()
                    ->live()
                    ->rule(fn (Droplet $record, Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record, $get): void {
                        $size = Size::query()->find($value);
                        $diskGb = $size && $get('grow_disk') && $size->disk_gb > $record->disk_gb ? $size->disk_gb : $record->disk_gb;
                        $problem = $size ? Droplet::capacityProblemFor($size, $record, $diskGb) : null;

                        if ($problem !== null) {
                            $fail($problem);
                        }
                    }),
                Toggle::make('grow_disk')
                    ->label(fn (Get $get): string => 'Aumentar o disco para '.Size::query()->find($get('size_id'))?->disk_gb.' GB')
                    ->helperText('Não dá para desfazer: o disco nunca diminui. Desmarcado, muda só CPU e memória.')
                    ->default(true)
                    ->visible(fn (Droplet $record, Get $get): bool => (Size::query()->find($get('size_id'))?->disk_gb ?? 0) > $record->disk_gb),
            ])
            ->action(function (Droplet $record, array $data): void {
                $size = Size::query()->findOrFail($data['size_id']);

                $record->update(['pending_action' => DropletTask::Resize]);
                ResizeDroplet::dispatch($record, $size, (bool) ($data['grow_disk'] ?? false));
                Notification::make()->info()->title("Redimensionando {$record->name} para {$size->name}…")->send();
            });
    }

    public static function destroy(): Action
    {
        return Action::make('destroy')
            ->label('Excluir')
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->visible(fn (Droplet $record): bool => $record->canBeDeleted())
            ->requiresConfirmation()
            ->modalHeading(fn (Droplet $record): string => "Excluir {$record->name}?")
            ->modalDescription('Apaga a máquina, o disco e todos os snapshots dela. Não dá para desfazer.')
            ->modalSubmitActionLabel('Excluir para sempre')
            ->schema([
                TextInput::make('confirmation')
                    ->label('Digite o nome do droplet para confirmar')
                    ->required()
                    ->rule(fn (Droplet $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                        if ($value !== $record->name) {
                            $fail('O nome não confere.');
                        }
                    }),
            ])
            ->action(function (Droplet $record, array $data, Component $livewire): void {
                if (($data['confirmation'] ?? null) !== $record->name) {
                    return;
                }

                $record->update(['status' => DropletStatus::Deleting, 'pending_action' => null]);
                DestroyDroplet::dispatch($record);
                Notification::make()->info()->title("Excluindo {$record->name}…")->send();

                if ($livewire instanceof ViewRecord) {
                    $livewire->redirect(DropletResource::getUrl());
                }
            });
    }
}
