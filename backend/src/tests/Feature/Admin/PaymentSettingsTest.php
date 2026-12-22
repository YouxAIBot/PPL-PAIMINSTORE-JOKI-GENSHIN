<?php

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Filament\Admin\Pages\PaymentSettings;
use App\Models\ActivityLog;
use App\Models\PaymentSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('public', ['url' => 'https://beckend.test/storage']);
    config(['app.url' => 'https://beckend.test']);
    Role::findOrCreate('super_admin', 'web');
    $admin = User::factory()->create(['role' => UserRole::Admin, 'status' => UserStatus::Active]);
    $admin->assignRole('super_admin');
    $this->actingAs($admin);
});

it('QRIS yang diunggah admin tampil di aplikasi', function () {
    $this->get('/admin/pengaturan-pembayaran')->assertOk()->assertSee('Gambar QRIS');

    Livewire::test(PaymentSettings::class)
        ->fillForm(['qris_path' => UploadedFile::fake()->image('qris.png', 300, 300)])
        ->call('save')
        ->assertHasNoFormErrors();

    Sanctum::actingAs(User::factory()->create(['role' => UserRole::Customer]));
    $url = $this->getJson('http://10.0.2.2:8000/api/v1/payments/manual-info')
        ->assertOk()->assertJsonPath('data.bank_name', '')->json('data.qris_url');

    expect($url)->toStartWith('http://10.0.2.2:8000/storage/qris/')
        ->and(PaymentSetting::count())->toBe(1)
        ->and(ActivityLog::where('action', 'payment.settings.updated')->count())->toBe(1);
    Storage::disk('public')->assertExists(PaymentSetting::first()->qris_path);
});

it('rekening bisa diubah dan QRIS bisa dihapus tanpa menambah baris', function () {
    PaymentSetting::create(['qris_path' => null, 'bank_name' => 'BCA', 'account_number' => '111', 'account_name' => 'Lama']);

    Livewire::test(PaymentSettings::class)
        ->assertFormSet(['bank_name' => 'BCA'])
        ->fillForm(['bank_name' => 'BRI', 'account_number' => '222-333', 'account_name' => 'Paiminstore'])
        ->call('save')->assertHasNoFormErrors();

    expect(PaymentSetting::count())->toBe(1)->and(PaymentSetting::first()->account_number)->toBe('222-333');
});

it('menolak file selain gambar dan rekening yang tidak lengkap', function () {
    Livewire::test(PaymentSettings::class)
        ->fillForm(['qris_path' => UploadedFile::fake()->create('qris.pdf', 10, 'application/pdf')])
        ->call('save')->assertHasFormErrors(['qris_path']);

    Livewire::test(PaymentSettings::class)
        ->fillForm(['bank_name' => 'BCA', 'account_number' => null])
        ->call('save')->assertHasFormErrors(['account_number']);
});
