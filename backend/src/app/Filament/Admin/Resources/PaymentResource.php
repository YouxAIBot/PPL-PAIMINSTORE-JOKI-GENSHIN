<?php

namespace App\Filament\Admin\Resources;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Filament\Admin\Resources\PaymentResource\Pages;
use App\Models\Payment;
use App\Notifications\OrderStatusNotification;
use App\Services\Audit\ActivityLogger;
use App\Services\Payment\MidtransRefundService;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PaymentResource extends Resource
{
    protected static ?string $model = Payment::class;

    protected static ?string $navigationIcon = 'heroicon-o-credit-card';

    protected static ?string $navigationGroup = 'Transaksi';

    protected static ?string $navigationLabel = 'Pembayaran';

    protected static ?string $modelLabel = 'Pembayaran';

    protected static ?string $pluralModelLabel = 'Pembayaran';

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'gateway_ref';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Pembayaran')->schema([
                Forms\Components\Select::make('order_id')
                    ->label('Order')
                    ->relationship('order', 'order_no')
                    ->searchable()
                    ->preload()
                    ->required(),
                Forms\Components\Select::make('method')
                    ->label('Metode')
                    ->options(static::methodOptions())
                    ->required()
                    ->default(PaymentMethod::Gateway->value),
                Forms\Components\TextInput::make('gateway_ref')
                    ->label('Referensi gateway')
                    ->required()
                    ->maxLength(255)
                    ->unique(ignoreRecord: true)
                    ->helperText('Untuk transfer manual, isi referensi buatan sendiri.'),
                Forms\Components\TextInput::make('amount')
                    ->label('Jumlah')
                    ->numeric()
                    ->required()
                    ->prefix('Rp'),
                Forms\Components\Select::make('status')
                    ->label('Status')
                    ->options(static::statusOptions())
                    ->required()
                    ->default(PaymentStatus::Pending->value),
                Forms\Components\TextInput::make('refunded_amount')
                    ->label('Jumlah refund')
                    ->numeric()
                    ->default(0)
                    ->prefix('Rp'),
                Forms\Components\TextInput::make('proof_url')
                    ->label('Bukti transfer (URL)')
                    ->maxLength(255)
                    ->columnSpanFull(),
                Forms\Components\Select::make('verified_by')
                    ->label('Diverifikasi oleh')
                    ->relationship('verifier', 'name')
                    ->searchable()
                    ->preload()
                    ->placeholder('Belum diverifikasi'),
                Forms\Components\DateTimePicker::make('paid_at')
                    ->label('Dibayar pada'),
                Forms\Components\DateTimePicker::make('refunded_at')
                    ->label('Direfund pada'),
            ])->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->actionsColumnLabel('Aksi')
            ->columns([
                Tables\Columns\TextColumn::make('order.order_no')
                    ->label('Nomor order')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('method')
                    ->label('Metode')
                    ->badge()
                    ->formatStateUsing(fn (PaymentMethod $state): string => $state->label())
                    ->color(fn (PaymentMethod $state): string => $state === PaymentMethod::Gateway ? 'info' : 'gray'),
                Tables\Columns\TextColumn::make('gateway_ref')
                    ->label('Referensi')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('amount')
                    ->label('Jumlah')
                    ->money('IDR', divideBy: 1)
                    ->sortable(),
                Tables\Columns\TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (PaymentStatus $state): string => $state->label())
                    ->color(fn (PaymentStatus $state): string => static::statusColor($state))
                    ->sortable(),
                Tables\Columns\TextColumn::make('proof_url')
                    ->label('Bukti transfer')
                    ->formatStateUsing(fn (?string $state): string => $state ? 'Lihat bukti' : '-')
                    ->url(fn (Payment $record): ?string => $record->proof_url)
                    ->openUrlInNewTab()
                    ->placeholder('-')
                    ->toggleable(),
                Tables\Columns\TextColumn::make('paid_at')
                    ->label('Dibayar')
                    ->dateTime('d M Y H:i')
                    ->placeholder('-')
                    ->sortable(),
                Tables\Columns\TextColumn::make('verifier.name')
                    ->label('Verifikator')
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->label('Status')
                    ->options(static::statusOptions()),
                Tables\Filters\SelectFilter::make('method')
                    ->label('Metode')
                    ->options(static::methodOptions()),
            ])
            ->actions([
                Tables\Actions\Action::make('verifikasi')
                    ->label('Verifikasi transfer')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->requiresConfirmation()
                    ->visible(fn (Payment $record): bool => $record->method === PaymentMethod::Manual && $record->status === PaymentStatus::Pending)
                    ->action(fn (Payment $record) => static::verify($record)),
                Tables\Actions\Action::make('tolak')
                    ->label('Tolak transfer')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->visible(fn (Payment $record): bool => $record->method === PaymentMethod::Manual && $record->status === PaymentStatus::Pending)
                    ->action(fn (Payment $record) => static::reject($record)),
                Tables\Actions\Action::make('refund')
                    ->label('Refund')
                    ->icon('heroicon-o-arrow-uturn-left')
                    ->color('warning')
                    ->visible(fn (Payment $record): bool => $record->status === PaymentStatus::Paid
                        && (float) $record->refunded_amount < (float) $record->amount)
                    ->form([
                        Forms\Components\TextInput::make('refunded_amount')
                            ->label('Jumlah refund')
                            ->numeric()
                            ->required()
                            ->minValue(1)
                            ->maxValue(fn (Payment $record): float => max(0, (float) $record->amount - (float) $record->refunded_amount))
                            ->default(fn (Payment $record): float => max(0, (float) $record->amount - (float) $record->refunded_amount)),
                    ])
                    ->action(fn (Payment $record, array $data) => static::refund($record, (float) $data['refunded_amount'])),
                Tables\Actions\EditAction::make(),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function verify(Payment $payment): void
    {
        $order = DB::transaction(function () use ($payment) {
            $payment->update([
                'status' => PaymentStatus::Paid,
                'verified_by' => Auth::id(),
                'paid_at' => now(),
            ]);

            $order = $payment->order()->lockForUpdate()->firstOrFail();
            if ($order->status === OrderStatus::PendingPayment) {
                $order->update(['status' => OrderStatus::Queued, 'paid_at' => now()]);
            }

            app(ActivityLogger::class)->record(
                actorId: Auth::id(),
                action: 'payment.manual.verified',
                entityType: 'payment',
                entityId: (int) $payment->getKey(),
                meta: ['order_no' => $order->order_no],
                ip: request()->ip(),
            );

            return $order;
        });

        $order->user->notify(new OrderStatusNotification(
            'Pembayaran diterima',
            'Pesanan #'.$order->order_no.' sudah masuk antrean.',
            $order->order_no,
        ));

        Notification::make()->title('Pembayaran diverifikasi')->success()->send();
    }

    public static function reject(Payment $payment): void
    {
        $order = DB::transaction(function () use ($payment) {
            $payment->update([
                'status' => PaymentStatus::Failed,
                'verified_by' => Auth::id(),
            ]);

            $order = $payment->order()->lockForUpdate()->firstOrFail();
            if ($order->status === OrderStatus::PendingPayment) {
                $order->update(['status' => OrderStatus::Cancelled, 'cancel_reason' => 'Bukti pembayaran ditolak admin']);
            }

            app(ActivityLogger::class)->record(
                actorId: Auth::id(),
                action: 'payment.manual.rejected',
                entityType: 'payment',
                entityId: (int) $payment->getKey(),
                meta: ['order_no' => $order->order_no],
                ip: request()->ip(),
            );

            return $order;
        });

        $order->user->notify(new OrderStatusNotification(
            'Bukti pembayaran ditolak',
            'Bukti untuk pesanan #'.$order->order_no.' ditolak. Silakan hubungi admin.',
            $order->order_no,
        ));

        Notification::make()->title('Pembayaran ditolak')->danger()->send();
    }

    public static function refund(Payment $payment, float $amount): void
    {
        $amount = round($amount, 2);
        $remaining = round((float) $payment->amount - (float) $payment->refunded_amount, 2);

        if ($amount <= 0 || $amount > $remaining) {
            throw ValidationException::withMessages([
                'refunded_amount' => 'Jumlah refund harus lebih dari 0 dan tidak melebihi sisa yang bisa direfund.',
            ]);
        }

        $result = DB::transaction(function () use ($payment, $amount): array {
            $locked = Payment::query()->whereKey($payment->getKey())->lockForUpdate()->firstOrFail();
            $remaining = round((float) $locked->amount - (float) $locked->refunded_amount, 2);

            if ($amount > $remaining) {
                throw ValidationException::withMessages([
                    'refunded_amount' => 'Jumlah refund melebihi sisa pembayaran.',
                ]);
            }

            if ($locked->method === PaymentMethod::Gateway) {
                app(MidtransRefundService::class)->refund($locked, $amount);
            }

            $totalRefunded = round((float) $locked->refunded_amount + $amount, 2);
            $isFull = $totalRefunded >= round((float) $locked->amount, 2);

            $locked->update([
                'status' => $isFull ? PaymentStatus::Refunded : PaymentStatus::Paid,
                'refunded_amount' => $totalRefunded,
                'refunded_at' => now(),
            ]);

            $order = $locked->order()->lockForUpdate()->firstOrFail();
            if ($isFull) {
                $order->update(['status' => OrderStatus::Cancelled, 'cancel_reason' => 'Pembayaran direfund']);
            }

            app(ActivityLogger::class)->record(
                actorId: Auth::id(),
                action: $isFull ? 'payment.refunded' : 'payment.refunded.partial',
                entityType: 'payment',
                entityId: (int) $locked->getKey(),
                meta: [
                    'order_no' => $order->order_no,
                    'amount' => $amount,
                    'total_refunded' => $totalRefunded,
                    'full' => $isFull,
                ],
                ip: request()->ip(),
            );

            return ['order' => $order, 'full' => $isFull, 'total' => $totalRefunded];
        });

        $result['order']->user->notify(new OrderStatusNotification(
            $result['full'] ? 'Refund penuh diproses' : 'Refund sebagian diproses',
            'Refund Rp '.number_format($amount, 0, ',', '.').' untuk pesanan #'.$result['order']->order_no.' sudah diproses.'
                .($result['full'] ? ' Pesanan dibatalkan.' : ''),
            $result['order']->order_no,
        ));

        Notification::make()
            ->title($result['full'] ? 'Refund penuh diproses' : 'Refund sebagian diproses')
            ->success()
            ->send();
    }

    /**
     * @return array<string, string>
     */
    public static function statusOptions(): array
    {
        return collect(PaymentStatus::cases())
            ->mapWithKeys(fn (PaymentStatus $status): array => [$status->value => $status->label()])
            ->all();
    }

    /**
     * @return array<string, string>
     */
    public static function methodOptions(): array
    {
        return collect(PaymentMethod::cases())
            ->mapWithKeys(fn (PaymentMethod $method): array => [$method->value => $method->label()])
            ->all();
    }

    public static function statusColor(PaymentStatus $status): string
    {
        return match ($status) {
            PaymentStatus::Pending => 'warning',
            PaymentStatus::Paid => 'success',
            PaymentStatus::Failed => 'danger',
            PaymentStatus::Refunded => 'gray',
        };
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPayments::route('/'),
            'create' => Pages\CreatePayment::route('/create'),
            'edit' => Pages\EditPayment::route('/{record}/edit'),
        ];
    }
}
