<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\ExploreRegionResource\Pages;
use App\Models\ExploreRegion;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Str;

/**
 * Wilayah Joki Explore Map: harga per daerah, harga per persen, dan daftar daerah.
 */
class ExploreRegionResource extends Resource
{
    protected static ?string $model = ExploreRegion::class;

    protected static ?string $navigationIcon = 'heroicon-o-map';

    protected static ?string $navigationGroup = 'Katalog';

    protected static ?string $navigationLabel = 'Wilayah Explore';

    protected static ?string $modelLabel = 'Wilayah Explore';

    protected static ?string $pluralModelLabel = 'Wilayah Explore';

    protected static ?int $navigationSort = 3;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Wilayah')->schema([
                Forms\Components\TextInput::make('name')
                    ->label('Nama wilayah')
                    ->required()
                    ->maxLength(255)
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn ($state, Forms\Set $set) => $set('slug', Str::slug((string) $state))),
                Forms\Components\TextInput::make('slug')
                    ->required()
                    ->maxLength(255)
                    ->unique(ignoreRecord: true),
                Forms\Components\TextInput::make('price_per_area')
                    ->label('Harga per daerah (progres maks 60%)')
                    ->numeric()
                    ->prefix('Rp')
                    ->minValue(0)
                    ->required(),
                Forms\Components\TextInput::make('price_per_percent')
                    ->label('Harga per persen')
                    ->numeric()
                    ->prefix('Rp')
                    ->minValue(0)
                    ->required(),
                Forms\Components\TextInput::make('sort')
                    ->label('Urutan')
                    ->numeric()
                    ->default(0),
                Forms\Components\Toggle::make('is_active')
                    ->label('Aktif')
                    ->default(true),
            ])->columns(2),
            Forms\Components\Section::make('Daerah')->schema([
                Forms\Components\Repeater::make('areas')
                    ->label('Daftar daerah')
                    ->relationship()
                    ->orderColumn('sort')
                    ->schema([
                        Forms\Components\TextInput::make('name')
                            ->label('Nama daerah')
                            ->required()
                            ->maxLength(255),
                        Forms\Components\Toggle::make('is_active')
                            ->label('Aktif')
                            ->default(true),
                    ])
                    ->columns(2)
                    ->addActionLabel('Tambah daerah'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')->label('Wilayah')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('price_per_area')->label('Per daerah')->money('IDR', divideBy: 1),
                Tables\Columns\TextColumn::make('price_per_percent')->label('Per persen')->money('IDR', divideBy: 1),
                Tables\Columns\TextColumn::make('areas_count')->label('Jumlah daerah')->counts('areas'),
                Tables\Columns\IconColumn::make('is_active')->label('Aktif')->boolean(),
            ])
            ->defaultSort('sort')
            ->actions([
                Tables\Actions\EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListExploreRegions::route('/'),
            'create' => Pages\CreateExploreRegion::route('/create'),
            'edit' => Pages\EditExploreRegion::route('/{record}/edit'),
        ];
    }
}
