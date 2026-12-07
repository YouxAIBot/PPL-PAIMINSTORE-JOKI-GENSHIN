<?php

namespace App\Filament\Admin\Resources;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Filament\Admin\Resources\UserResource\Pages;
use App\Models\User;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use App\Services\Audit\ActivityLogger;
use Filament\Tables\Actions\Action as TableAction;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $navigationIcon = 'heroicon-o-user-group';

    protected static ?string $navigationGroup = 'Administrasi';

    protected static ?string $navigationLabel = 'Pengguna';

    protected static ?string $modelLabel = 'Pengguna';

    protected static ?string $pluralModelLabel = 'Pengguna';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 1;

    public static function getNavigationBadge(): ?string
    {
        return static::getModel()::count();
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'email', 'roles.name'];
    }

    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return [
            'Peran' => $record->roles->pluck('name')->implode(', '),
            'Email' => $record->email,
        ];
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([

                Forms\Components\Grid::make(2)
                    ->schema([
                        Forms\Components\TextInput::make('name')
                            ->label('Nama')
                            ->minLength(2)
                            ->maxLength(255)
                            ->columnSpan('full')
                            ->required(),
                        Forms\Components\FileUpload::make('avatar_url')
                            ->label('Avatar')
                            ->image()
                            ->optimize('webp')
                            ->imageEditor()
                            ->imagePreviewHeight('250')
                            ->panelAspectRatio('7:2')
                            ->panelLayout('integrated')
                            ->columnSpan('full'),
                        Forms\Components\TextInput::make('email')
                            ->label('Email')
                            ->required()
                            ->prefixIcon('heroicon-m-envelope')
                            ->columnSpan('full')
                            ->email(),

                        Forms\Components\TextInput::make('password')
                            ->label('Kata sandi')
                            ->password()
                            ->confirmed()
                            ->columnSpan(1)
                            ->dehydrateStateUsing(fn ($state) => Hash::make($state))
                            ->dehydrated(fn ($state) => filled($state))
                            ->required(fn (string $context): bool => $context === 'create'),
                        Forms\Components\TextInput::make('password_confirmation')
                            ->label('Konfirmasi kata sandi')
                            ->required(fn (string $context): bool => $context === 'create')
                            ->columnSpan(1)
                            ->password(),
                    ]),

                Forms\Components\Section::make('Akun')
                    ->schema([
                        Forms\Components\Select::make('role')
                            ->label('Peran')
                            ->options(collect(UserRole::cases())
                                ->mapWithKeys(fn (UserRole $role): array => [$role->value => $role->label()])
                                ->all())
                            ->required()
                            ->default(UserRole::Customer->value),
                        Forms\Components\Select::make('status')
                            ->label('Status akun')
                            ->options(collect(UserStatus::cases())
                                ->mapWithKeys(fn (UserStatus $status): array => [$status->value => $status->label()])
                                ->all())
                            ->required()
                            ->default(UserStatus::Active->value),
                        Forms\Components\Toggle::make('show_on_leaderboard')
                            ->label('Tampil di papan peringkat')
                            ->default(true),
                    ])
                    ->columns(3),

                Forms\Components\Section::make('Akses tambahan')
                    ->schema([
                        Forms\Components\Select::make('roles')
                            ->required()
                            ->multiple()
                            ->relationship('roles', 'name')
                            ->label('Peran tambahan'),
                    ])
                    ->columns(1),

            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->actionsColumnLabel('Aksi')
            ->columns([
                Tables\Columns\TextColumn::make('id')
                    ->label('ID')
                    ->sortable()
                    ->searchable(),
                Tables\Columns\TextColumn::make('name')
                    ->label('Nama')
                    ->sortable()
                    ->searchable(),
                Tables\Columns\ImageColumn::make('avatar_url')
                    ->defaultImageUrl(url('https://www.gravatar.com/avatar/64e1b8d34f425d19e1ee2ea7236d3028?d=mp&r=g&s=250'))
                    ->label('Avatar')
                    ->circular(),
                Tables\Columns\TextColumn::make('email')
                    ->label('Email')
                    ->sortable()
                    ->searchable(),
                Tables\Columns\TextColumn::make('role')
                    ->label('Peran')
                    ->badge()
                    ->formatStateUsing(fn (UserRole $state): string => $state->label())
                    ->color(fn (UserRole $state): string => match ($state) {
                        UserRole::Admin => 'danger',
                        UserRole::Booster => 'info',
                        UserRole::Customer => 'gray',
                    })
                    ->sortable(),
                Tables\Columns\TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (UserStatus $state): string => $state->label())
                    ->color(fn (UserStatus $state): string => $state === UserStatus::Active ? 'success' : 'danger')
                    ->sortable(),
                Tables\Columns\TextColumn::make('roles.name')
                    ->label('Peran tambahan')
                    ->badge()
                    ->sortable()
                    ->searchable(),
                Tables\Columns\TextColumn::make('created_at')
                    ->label('Dibuat')
                    ->date()
                    ->sortable()
                    ->searchable(),

            ])
            ->filters([
                Tables\Filters\SelectFilter::make('role')
                    ->label('Peran')
                    ->options(collect(UserRole::cases())
                        ->mapWithKeys(fn (UserRole $role): array => [$role->value => $role->label()])
                        ->all()),
                Tables\Filters\SelectFilter::make('status')
                    ->label('Status akun')
                    ->options(collect(UserStatus::cases())
                        ->mapWithKeys(fn (UserStatus $status): array => [$status->value => $status->label()])
                        ->all()),
            ])
            ->actions([
                TableAction::make('blokir')
                    ->label('Blokir')
                    ->icon('heroicon-o-lock-closed')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->visible(fn (User $record): bool => $record->status === UserStatus::Active && $record->getKey() !== Auth::id())
                    ->action(function (User $record): void {
                        DB::transaction(function () use ($record): void {
                            $record->update(['status' => UserStatus::Banned]);
                            $record->tokens()->delete();
                            app(ActivityLogger::class)->record(
                                actorId: Auth::id(),
                                action: 'user.blocked',
                                entityType: 'user',
                                entityId: (int) $record->getKey(),
                                ip: request()->ip(),
                            );
                        });
                    }),
                TableAction::make('bukaBlokir')
                    ->label('Buka blokir')
                    ->icon('heroicon-o-lock-open')
                    ->color('success')
                    ->visible(fn (User $record): bool => $record->status === UserStatus::Banned)
                    ->action(function (User $record): void {
                        $record->update(['status' => UserStatus::Active]);
                        app(ActivityLogger::class)->record(
                            actorId: Auth::id(),
                            action: 'user.unblocked',
                            entityType: 'user',
                            entityId: (int) $record->getKey(),
                            ip: request()->ip(),
                        );
                    }),
                TableAction::make('resetPassword')
                    ->label('Reset kata sandi')
                    ->icon('heroicon-o-key')
                    ->color('warning')
                    ->form([
                        Forms\Components\TextInput::make('password')
                            ->label('Kata sandi baru')
                            ->password()
                            ->required()
                            ->rule(Password::default()),
                        Forms\Components\TextInput::make('password_confirmation')
                            ->label('Konfirmasi kata sandi baru')
                            ->password()
                            ->required()
                            ->same('password'),
                    ])
                    ->action(function (User $record, array $data): void {
                        $record->update(['password' => Hash::make($data['password'])]);
                        $record->tokens()->delete();
                        app(ActivityLogger::class)->record(
                            actorId: Auth::id(),
                            action: 'user.password.reset',
                            entityType: 'user',
                            entityId: (int) $record->getKey(),
                            ip: request()->ip(),
                        );
                    }),
                Tables\Actions\ViewAction::make(),
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),

            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    // Tables\Actions\DeleteBulkAction::make(),
                ]),
            ])
            ->emptyStateActions([
                Tables\Actions\CreateAction::make(),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListUsers::route('/'),
            'create' => Pages\CreateUser::route('/create'),
            'edit' => Pages\EditUser::route('/{record}/edit'),
        ];
    }
}
