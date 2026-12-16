<?php

namespace App\Filament\Resources\Sizes;

use App\Filament\Resources\Sizes\Pages\ManageSizes;
use App\Models\Size;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class SizeResource extends Resource
{
    protected static ?string $model = Size::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCpuChip;

    protected static string|UnitEnum|null $navigationGroup = 'Catálogo';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'tamanhos';

    protected static ?string $modelLabel = 'tamanho';

    protected static ?string $pluralModelLabel = 'tamanhos';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Nome')
                    ->required()
                    ->maxLength(60)
                    ->unique(ignoreRecord: true),
                TextInput::make('vcpus')
                    ->label('vCPUs')
                    ->integer()
                    ->required()
                    ->minValue(1)
                    ->maxValue(64),
                TextInput::make('memory_mb')
                    ->label('Memória (MB)')
                    ->integer()
                    ->required()
                    ->minValue(256)
                    ->maxValue(262144)
                    ->step(256),
                TextInput::make('disk_gb')
                    ->label('Disco (GB)')
                    ->integer()
                    ->required()
                    ->minValue(5)
                    ->maxValue(4096),
                Toggle::make('is_active')
                    ->label('Disponível para novos droplets')
                    ->default(true),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('memory_mb')
            ->columns([
                TextColumn::make('name')
                    ->label('Nome')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('vcpus')
                    ->label('vCPUs')
                    ->sortable(),
                TextColumn::make('memory_mb')
                    ->label('Memória')
                    ->suffix(' MB')
                    ->sortable(),
                TextColumn::make('disk_gb')
                    ->label('Disco')
                    ->suffix(' GB')
                    ->sortable(),
                IconColumn::make('is_active')
                    ->label('Disponível')
                    ->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageSizes::route('/'),
        ];
    }
}
