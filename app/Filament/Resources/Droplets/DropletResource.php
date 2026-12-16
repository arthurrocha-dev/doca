<?php

namespace App\Filament\Resources\Droplets;

use App\Enums\DropletStatus;
use App\Filament\Resources\Droplets\Pages\CreateDroplet;
use App\Filament\Resources\Droplets\Pages\DropletTerminal;
use App\Filament\Resources\Droplets\Pages\ListDroplets;
use App\Filament\Resources\Droplets\Pages\ViewDroplet;
use App\Filament\Resources\Droplets\RelationManagers\SnapshotsRelationManager;
use App\Incus\CloudInit;
use App\Incus\InstanceType;
use App\Models\Droplet;
use App\Models\Size;
use BackedEnum;
use Closure;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class DropletResource extends Resource
{
    protected static ?string $model = Droplet::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedServerStack;

    protected static string|UnitEnum|null $navigationGroup = 'Infraestrutura';

    protected static ?string $slug = 'droplets';

    protected static ?string $modelLabel = 'droplet';

    protected static ?string $pluralModelLabel = 'droplets';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Sistema')
                    ->schema([
                        Select::make('image_id')
                            ->label('Imagem')
                            ->relationship('image', 'name', fn ($query) => $query->active()->orderBy('name'))
                            ->required()
                            ->preload(),
                        Radio::make('type')
                            ->label('Tipo')
                            ->options(InstanceType::class)
                            ->default(InstanceType::Container->value)
                            ->required(),
                    ]),
                Section::make('Tamanho')
                    ->schema([
                        Radio::make('size_id')
                            ->hiddenLabel()
                            ->options(fn (): array => Size::query()->active()->orderBy('memory_mb')->pluck('name', 'id')->all())
                            ->descriptions(fn (): array => Size::query()->active()->get()->mapWithKeys(fn (Size $size) => [$size->id => $size->summary()])->all())
                            ->required()
                            ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                                $size = Size::query()->find($value);
                                $problem = $size ? Droplet::capacityProblemFor($size) : null;

                                if ($problem !== null) {
                                    $fail($problem);
                                }
                            }),
                    ]),
                Section::make('Acesso')
                    ->schema([
                        TextInput::make('username')
                            ->label('Usuário')
                            ->helperText('Criado com sudo. Login só por chave SSH; senha desativada.')
                            ->required()
                            ->maxLength(32)
                            ->regex(CloudInit::USERNAME_PATTERN)
                            ->notIn(CloudInit::RESERVED_USERNAMES)
                            ->validationMessages([
                                'regex' => 'Use letras minúsculas, números, "-" ou "_", começando por letra.',
                                'not_in' => 'Esse nome é reservado pelo sistema.',
                            ]),
                        CheckboxList::make('sshKeys')
                            ->label('Chaves SSH')
                            ->relationship('sshKeys', 'name')
                            ->required()
                            ->helperText('Cadastre chaves em Acesso › Chaves SSH.'),
                    ]),
                Section::make('Identificação')
                    ->schema([
                        TextInput::make('name')
                            ->label('Nome (hostname)')
                            ->required()
                            ->maxLength(63)
                            ->regex(Droplet::NAME_PATTERN)
                            ->unique()
                            ->validationMessages([
                                'regex' => 'Use letras minúsculas, números e "-", começando por letra.',
                            ])
                            ->placeholder('web-1'),
                    ]),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Visão geral')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('status')
                            ->label('Status')
                            ->badge(),
                        TextEntry::make('pending_action')
                            ->label('Em andamento')
                            ->placeholder('Nada'),
                        TextEntry::make('ipv4')
                            ->label('IP interno')
                            ->fontFamily('mono')
                            ->copyable()
                            ->placeholder('Sem IP'),
                        TextEntry::make('ssh')
                            ->label('Acesso SSH')
                            ->state(fn (Droplet $record): ?string => $record->sshCommand())
                            ->fontFamily('mono')
                            ->copyable()
                            ->placeholder('Disponível quando o droplet tiver IP')
                            ->columnSpanFull(),
                        TextEntry::make('last_error')
                            ->label('Último erro')
                            ->color('danger')
                            ->visible(fn (Droplet $record): bool => filled($record->last_error))
                            ->columnSpanFull(),
                    ]),
                Section::make('Configuração')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('type')
                            ->label('Tipo')
                            ->badge(),
                        TextEntry::make('image.name')
                            ->label('Imagem'),
                        TextEntry::make('size')
                            ->label('Tamanho')
                            ->state(fn (Droplet $record): string => "{$record->size->name} — {$record->size->summary()}"),
                        TextEntry::make('username')
                            ->label('Usuário'),
                        TextEntry::make('sshKeys.name')
                            ->label('Chaves SSH')
                            ->badge()
                            ->placeholder('Nenhuma'),
                        TextEntry::make('provisioned_at')
                            ->label('Criado em')
                            ->dateTime('d/m/Y H:i')
                            ->placeholder('—'),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->poll('5s')
            ->columns([
                TextColumn::make('name')
                    ->label('Nome')
                    ->description(fn (Droplet $record): string => "{$record->image->name} · {$record->type->getLabel()}")
                    ->searchable()
                    ->sortable()
                    ->weight('semibold'),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->description(fn (Droplet $record): ?string => $record->pending_action?->getLabel())
                    ->tooltip(fn (Droplet $record): ?string => $record->last_error)
                    ->sortable(),
                TextColumn::make('ipv4')
                    ->label('IP interno')
                    ->fontFamily('mono')
                    ->copyable()
                    ->placeholder('—'),
                TextColumn::make('size.name')
                    ->label('Tamanho')
                    ->description(fn (Droplet $record): string => $record->size->summary()),
                TextColumn::make('created_at')
                    ->label('Criado')
                    ->since()
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(DropletStatus::class),
                SelectFilter::make('type')->label('Tipo')->options(InstanceType::class),
            ])
            ->recordActions([
                ViewAction::make()->label('Abrir'),
                ...DropletActions::all(),
            ])
            ->emptyStateHeading('Nenhum droplet ainda')
            ->emptyStateDescription('Crie o primeiro: escolha a imagem, o tamanho e a sua chave SSH.');
    }

    public static function getRelations(): array
    {
        return [
            SnapshotsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDroplets::route('/'),
            'create' => CreateDroplet::route('/criar'),
            'view' => ViewDroplet::route('/{record}'),
            'terminal' => DropletTerminal::route('/{record}/terminal'),
        ];
    }
}
