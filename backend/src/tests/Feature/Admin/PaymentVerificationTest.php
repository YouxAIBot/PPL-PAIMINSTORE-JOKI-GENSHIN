<?php

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Filament\Admin\Resources\PaymentResource;
use App\Models\JokiPackage;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Role::findOrCreate('super_admin', 'web');
    $this->admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
    $this->admin->assignRole('super_admin');
    $this->actingAs($this->admin);
    $this->seed(CatalogSeeder::class);
});

function adminPayment(User $user, array $attributes = []): Payment
{
    $package = JokiPackage::query()->firstOrFail();
    $order = Order::create(array_merge([
        'order_no' => 'PMS-ADMIN-'.uniqid(),
        'user_id' => $user->id,
        'package_id' => $package->id,
        'status' => OrderStatus::PendingPayment,
        'price_snapshot' => $package->price,
        'total_amount' => $package->price,
        'est_hours_snapshot' => $package->estimated_hours,
    ], $attributes));

    return Payment::create([
        'order_id' => $order->id,
        'method' => PaymentMethod::Manual,
        'gateway_ref' => 'MANUAL-'.uniqid(),
        'amount' => $order->total_amount,
        'status' => PaymentStatus::Pending,
        'proof_url' => '/storage/payments/proofs/bukti.jpg',
    ]);
}

it('menampilkan aksi verifikasi dan tautan bukti di daftar pembayaran', function () {
    $customer = User::factory()->create();
    adminPayment($customer);

    $this->get('/admin/payments')
        ->assertOk()
        ->assertSee('Verifikasi')
        ->assertSee('Lihat bukti');
});

it('memverifikasi pembayaran manual dan memasukkan order ke antrean', function () {
    $customer = User::factory()->create();
    $payment = adminPayment($customer);

    PaymentResource::verify($payment);

    expect($payment->fresh()->status)->toBe(PaymentStatus::Paid)
        ->and($payment->fresh()->verified_by)->toBe($this->admin->id)
        ->and($payment->order->fresh()->status)->toBe(OrderStatus::Queued)
        ->and($customer->notifications()->count())->toBe(1);
});

it('menolak bukti pembayaran manual dan membatalkan order', function () {
    $customer = User::factory()->create();
    $payment = adminPayment($customer);

    PaymentResource::reject($payment);

    expect($payment->fresh()->status)->toBe(PaymentStatus::Failed)
        ->and($payment->order->fresh()->status)->toBe(OrderStatus::Cancelled)
        ->and($payment->order->fresh()->cancel_reason)->toBe('Bukti pembayaran ditolak admin')
        ->and($customer->notifications()->count())->toBe(1);
});
