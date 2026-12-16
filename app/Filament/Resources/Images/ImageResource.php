<?php

namespace App\Filament\Resources\Images;

use App\Filament\Resources\Images\Pages\ManageImages;
use App\Models\Image;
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

class ImageResource extends Resource
{
    protected static ?string $model = Image::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquare3Stack3d;

    protected static string|UnitEnum|null $navigationGroup = 'Catálogo';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'imagens';

    protected static ?string $modelLabel = 'imagem';

    protected static ?string $pluralModelLabel = 'imagens';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Nome')
                    ->required()
                    ->maxLength(80),
                TextInput::make('distribution')
                    ->label('Distribuição')
                    ->required()
                    ->maxLength(40)
                    ->regex('/^[a-z0-9-]+$/')
                    ->placeholder('ubuntu'),
                TextInput::make('alias')
                    ->label('Alias no servidor de imagens')
                    ->helperText('Do images.linuxcontainers.org. Use a variante "cloud", que traz o cloud-init (ex.: ubuntu/24.04/cloud).')
                    ->required()
                    ->maxLength(120)
                    ->regex('#^[a-z0-9][a-z0-9.\-]*(/[a-z0-9][a-z0-9.\-]*)*/cloud$#')
                    ->unique(ignoreRecord: true)
                    ->columnSpanFull(),
                Toggle::make('is_active')
                    ->label('Disponível para novos droplets')
                    ->default(true),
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
                TextColumn::make('distribution')
                    ->label('Distribuição')
                    ->badge(),
                TextColumn::make('alias')
                    ->label('Alias')
                    ->fontFamily('mono'),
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
            'index' => ManageImages::route('/'),
        ];
    }
}
