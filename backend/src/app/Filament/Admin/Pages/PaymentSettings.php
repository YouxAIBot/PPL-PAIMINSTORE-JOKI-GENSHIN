<?php

namespace App\Filament\Admin\Pages;

use App\Models\PaymentSetting;
use App\Services\Audit\ActivityLogger;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

/**
 * @property Form $form
 */
class PaymentSettings extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $title = 'QRIS & Rekening';

    protected static ?string $slug = 'pengaturan-pembayaran';

    protected static string $view = 'filament.admin.pages.payment-settings';

    protected static string $layout = 'filament.admin.layouts.shell';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill(PaymentSetting::current()->only(['qris_path', 'bank_name', 'account_number', 'account_name']));
    }

    public function getHeading(): string
    {
        return '';
    }

    public function form(Form $form): Form
    {
        return $form
            ->statePath('data')
            ->schema([
                Section::make('QRIS')
                    ->description('Tampil di aplikasi saat pelanggan memilih QRIS atau transfer bank.')
                    ->schema([
                        FileUpload::make('qris_path')
                            ->label('Gambar QRIS')
                            ->helperText('JPG, PNG, atau WEBP, paling besar 2 MB. Potong gambarnya supaya kode QR terlihat besar dan jelas.')
                            ->disk('public')
                            ->directory('qris')
                            ->image()
                            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                            ->maxSize(2048)
                            ->imagePreviewHeight('260'),
                    ]),
                Section::make('Rekening bank')
                    ->description('Boleh dikosongkan kalau hanya memakai QRIS. Isi ketiganya kalau dipakai.')
                    ->schema([
                        TextInput::make('bank_name')->label('Bank')->maxLength(100)->requiredWith('account_number'),
                        TextInput::make('account_number')->label('Nomor rekening')->maxLength(50)->regex('/^[0-9 -]+$/')->requiredWith('bank_name'),
                        TextInput::make('account_name')->label('Atas nama')->maxLength(100)->requiredWith('account_number'),
                    ])->columns(3),
            ]);
    }

    public function save(): void
    {
        $setting = PaymentSetting::query()->first() ?? new PaymentSetting;
        $setting->fill($this->form->getState())->save();

        // Tujuan pembayaran menyangkut uang pelanggan, jadi setiap perubahan dicatat.
        app(ActivityLogger::class)->record(
            actorId: auth()->id(),
            action: 'payment.settings.updated',
            entityType: 'payment_setting',
            entityId: (int) $setting->getKey(),
            meta: ['changed' => array_values(array_diff(array_keys($setting->getChanges() ?: $setting->getAttributes()), ['id', 'created_at', 'updated_at']))],
            ip: request()->ip(),
        );

        Notification::make()->title('Pengaturan pembayaran disimpan')->success()->send();
    }
}
