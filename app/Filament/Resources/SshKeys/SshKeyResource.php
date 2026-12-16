<?php

namespace App\Filament\Resources\SshKeys;

use App\Filament\Resources\SshKeys\Pages\ManageSshKeys;
use App\Incus\SshPublicKey;
use App\Models\SshKey;
use BackedEnum;
use Closure;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use InvalidArgumentException;
use UnitEnum;

class SshKeyResource extends Resource
{
    protected static ?string $model = SshKey::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedKey;

    protected static string|UnitEnum|null $navigationGroup = 'Acesso';

    protected static ?string $slug = 'chaves-ssh';

    protected static ?string $modelLabel = 'chave SSH';

    protected static ?string $pluralModelLabel = 'chaves SSH';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Nome')
                    ->placeholder('notebook do trabalho')
                    ->required()
                    ->maxLength(80),
                Textarea::make('public_key')
                    ->label('Chave pública')
                    ->helperText('Conteúdo do arquivo .pub (ex.: ~/.ssh/id_ed25519.pub). Nunca cole a chave privada.')
                    ->required()
                    ->rows(4)
                    ->maxLength(16384)
                    ->rule(fn (?SshKey $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                        try {
                            $fingerprint = SshPublicKey::parse((string) $value)->fingerprint();
                        } catch (InvalidArgumentException $exception) {
                            $fail($exception->getMessage());

                            return;
                        }

                        $taken = SshKey::query()
                            ->where('fingerprint', $fingerprint)
                            ->when($record, fn ($query) => $query->whereKeyNot($record->getKey()))
                            ->exists();

                        if ($taken) {
                            $fail('Esta chave já está cadastrada.');
                        }
                    })
                    ->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->label('Nome')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('fingerprint')
                    ->label('Impressão digital')
                    ->fontFamily('mono')
                    ->copyable(),
                TextColumn::make('created_at')
                    ->label('Adicionada')
                    ->since()
                    ->sortable(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageSshKeys::route('/'),
        ];
    }
}
