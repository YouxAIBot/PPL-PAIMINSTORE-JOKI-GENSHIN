<?php

namespace App\Filament\Admin\Resources;

use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Filament\Admin\Resources\OrderResource\Pages;
use App\Models\JokiPackage;
use App\Models\Message;
use App\Models\Order;
use App\Services\Audit\ActivityLogger;
use App\Services\Order\ExploreApproval;
use Filament\Notifications\Notification;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class OrderResource extends Resource
{
    protected static ?string $model = Order::class;

    protected static ?string $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static ?string $navigationGroup = 'Transaksi';

    protected static ?string $navigationLabel = 'Order';

    protected static ?string $modelLabel = 'Order';

    protected static ?string $pluralModelLabel = 'Order';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'order_no';

    /** Badge jumlah order yang menunggu pembayaran. */
    public static function getNavigationBadge(): ?string
    {
        $count = static::getModel()::query()
            ->where('status', OrderStatus::PendingPayment)
            ->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Order')->schema([
                Forms\Components\TextInput::make('order_no')
                    ->label('Nomor order')
                    ->required()
                    ->maxLength(255)
                    ->unique(ignoreRecord: true)
                    ->default(fn (): string => 'ORD-' . now()->format('Ymd') . '-' . strtoupper(Str::random(4)))
                    ->disabled(fn (string $operation): bool => $operation === 'edit'),
                Forms\Components\Select::make('status')
                    ->label('Status')
                    ->options(static::statusOptions())
                    ->required()
                    ->default(OrderStatus::PendingPayment->value),
                Forms\Components\Select::make('user_id')
                    ->label('Pengguna')
                    ->relationship('user', 'name', fn ($query) => $query->where('role', UserRole::Customer->value))
                    ->searchable(['name', 'email'])
                    ->preload()
                    ->required(),
                Forms\Components\Select::make('booster_id')
                    ->label('Booster')
                    ->relationship('booster', 'name', fn ($query) => $query->where('role', UserRole::Booster->value))
                    ->searchable()
                    ->preload()
                    ->placeholder('Belum ditugaskan'),
                Forms\Components\Select::make('package_id')
                    ->label('Paket')
                    ->relationship('package', 'name')
                    ->searchable()
                    ->preload()
                    ->required(fn (?Order $record): bool => $record?->region_id === null)
                    ->visible(fn (?Order $record): bool => $record?->region_id === null)
                    ->live()
                    ->afterStateUpdated(function ($state, Forms\Set $set): void {
                        $package = JokiPackage::query()->find($state);

                        if ($package) {
                            $set('price_snapshot', $package->price);
                            $set('total_amount', $package->price);
                            $set('est_hours_snapshot', $package->estimated_hours);
                        }
                    }),
                Forms\Components\TextInput::make('price_snapshot')
                    ->label('Harga saat pesan')
                    ->numeric()
                    ->required()
                    ->prefix('Rp'),
                Forms\Components\TextInput::make('total_amount')
                    ->label('Total tagihan')
                    ->numeric()
                    ->required()
                    ->prefix('Rp'),
                Forms\Components\TextInput::make('est_hours_snapshot')
                    ->label('Estimasi jam saat pesan')
                    ->numeric()
                    ->required()
                    ->suffix('jam'),
                Forms\Components\TextInput::make('queue_priority')
                    ->label('Prioritas antrian')
                    ->numeric()
                    ->default(0)
                    ->helperText('Angka lebih besar didahulukan.'),
                Forms\Components\Textarea::make('customer_notes')
                    ->label('Catatan pengguna')
                    ->rows(2)
                    ->columnSpanFull(),
                Forms\Components\Textarea::make('cancel_reason')
                    ->label('Alasan batal')
                    ->rows(2)
                    ->columnSpanFull(),
            ])->columns(2),

            Forms\Components\Section::make('Jejak waktu')->schema([
                Forms\Components\DateTimePicker::make('paid_at')
                    ->label('Dibayar pada'),
                Forms\Components\DateTimePicker::make('started_at')
                    ->label('Mulai dikerjakan'),
                Forms\Components\DateTimePicker::make('completed_at')
                    ->label('Selesai'),
            ])->columns(3)->collapsed(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->actionsColumnLabel('Aksi')
            ->columns([
                Tables\Columns\TextColumn::make('order_no')
                    ->label('Nomor')
                    ->searchable()
                    ->sortable()
                    ->copyable(),
                Tables\Columns\TextColumn::make('user.name')
                    ->label('Pengguna')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('layanan')
                    ->label('Paket')
                    ->state(fn (Order $record): string => $record->display_name)
                    ->toggleable(),
                Tables\Columns\TextColumn::make('booster.name')
                    ->label('Booster')
                    ->placeholder('Belum ada')
                    ->searchable()
                    ->toggleable(),
                Tables\Columns\TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (OrderStatus $state, Order $record): string => $record->awaitingAdmin() ? 'Menunggu Admin' : $state->label())
                    ->color(fn (OrderStatus $state, Order $record): string => $record->awaitingAdmin() ? 'gray' : static::statusColor($state))
                    ->sortable(),
                Tables\Columns\TextColumn::make('total_amount')
                    ->label('Total')
                    ->money('IDR', divideBy: 1)
                    ->sortable(),
                Tables\Columns\TextColumn::make('paid_at')
                    ->label('Dibayar')
                    ->dateTime('d M Y H:i')
                    ->placeholder('-')
                    ->sortable()
                    ->toggleable(),
                Tables\Columns\TextColumn::make('created_at')
                    ->label('Dibuat')
                    ->dateTime('d M Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->label('Status')
                    ->options(static::statusOptions()),
                Tables\Filters\SelectFilter::make('package_id')
                    ->label('Paket')
                    ->relationship('package', 'name')
                    ->searchable(),
                Tables\Filters\Filter::make('created_at')
                    ->form([
                        Forms\Components\DatePicker::make('dari')->label('Dari tanggal'),
                        Forms\Components\DatePicker::make('sampai')->label('Sampai tanggal'),
                    ])
                    ->query(fn ($query, array $data) => $query
                        ->when($data['dari'] ?? null, fn ($q, $date) => $q->whereDate('created_at', '>=', $date))
                        ->when($data['sampai'] ?? null, fn ($q, $date) => $q->whereDate('created_at', '<=', $date))),
            ])
            ->actions([
                ...static::exploreActions(),
                Tables\Actions\Action::make('lihatKredensial')
                    ->label('Lihat kredensial')
                    ->icon('heroicon-o-eye')
                    ->visible(fn (Order $record): bool => $record->gameAccount()->exists())
                    ->modalHeading(fn (Order $record): string => 'Kredensial ' . $record->order_no)
                    ->modalDescription('Akses kredensial akan dicatat di log audit.')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Tutup')
                    ->modalContent(function (Order $record) {
                        $account = $record->gameAccount()->firstOrFail();
                        $credentials = $account->credential_encrypted;
                        app(ActivityLogger::class)->record(
                            actorId: Auth::id(),
                            action: 'order.credentials.viewed',
                            entityType: 'order',
                            entityId: (int) $record->getKey(),
                            meta: ['order_no' => $record->order_no],
                            ip: request()->ip(),
                        );

                        return view('filament.admin.orders.credentials', [
                            'uid' => $account->uid,
                            'server' => $account->server->value,
                            'credentials' => is_array($credentials) ? $credentials : [],
                        ]);
                    }),
                Tables\Actions\EditAction::make(),
            ])
            ->defaultSort('created_at', 'desc');
    }

    /**
     * Tombol setujui dan tolak pesanan Explore Map. Dipakai di daftar order dan di riwayat chat.
     *
     * @return array<int, Tables\Actions\Action>
     */
    public static function exploreActions(): array
    {
        $order = fn (Order|Message $record): ?Order => $record instanceof Message ? $record->order : $record;

        return [
            Tables\Actions\Action::make('setujuiExplore')
                ->label('Setujui')
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->visible(fn (Order|Message $record): bool => (bool) $order($record)?->awaitingAdmin())
                ->modalHeading(fn (Order|Message $record): string => 'Setujui ' . $order($record)?->order_no)
                ->modalDescription('Pengguna akan menerima tombol Bayar Sekarang di chat.')
                ->fillForm(fn (Order|Message $record): array => ['total' => (int) $order($record)?->total_amount])
                ->form([
                    Forms\Components\Placeholder::make('rincian')
                        ->label('Rincian')
                        ->content(fn (Order|Message $record): string => $order($record)->exploreItems
                            ->map(fn ($item): string => $item->area_name . ($item->progress === null ? '' : ' ' . $item->progress . '% → 100%') . ' (Rp ' . number_format((int) $item->price, 0, ',', '.') . ')')
                            ->implode(', ')),
                    Forms\Components\TextInput::make('total')
                        ->label('Total yang ditagih')
                        ->numeric()
                        ->prefix('Rp')
                        ->minValue(1000)
                        ->required(),
                    Forms\Components\Textarea::make('note')
                        ->label('Catatan untuk pengguna')
                        ->rows(2),
                ])
                ->action(function (Order|Message $record, array $data) use ($order): void {
                    app(ExploreApproval::class)->approve($order($record), (int) $data['total'], (int) Auth::id(), $data['note'] ?? null);
                    Notification::make()->title('Pesanan disetujui')->success()->send();
                }),
            Tables\Actions\Action::make('tolakExplore')
                ->label('Tolak')
                ->icon('heroicon-o-x-circle')
                ->color('danger')
                ->visible(fn (Order|Message $record): bool => (bool) $order($record)?->awaitingAdmin())
                ->form([
                    Forms\Components\Textarea::make('reason')
                        ->label('Alasan')
                        ->required()
                        ->rows(2),
                ])
                ->action(function (Order|Message $record, array $data) use ($order): void {
                    app(ExploreApproval::class)->reject($order($record), (string) $data['reason'], (int) Auth::id());
                    Notification::make()->title('Pesanan ditolak')->danger()->send();
                }),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function statusOptions(): array
    {
        return collect(OrderStatus::cases())
            ->mapWithKeys(fn (OrderStatus $status): array => [$status->value => $status->label()])
            ->all();
    }

    public static function statusColor(OrderStatus $status): string
    {
        return match ($status) {
            OrderStatus::PendingPayment => 'warning',
            OrderStatus::Queued => 'info',
            OrderStatus::InProgress => 'primary',
            OrderStatus::Completed => 'success',
            OrderStatus::Cancelled => 'danger',
        };
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListOrders::route('/'),
            'create' => Pages\CreateOrder::route('/create'),
            'edit' => Pages\EditOrder::route('/{record}/edit'),
        ];
    }
}
