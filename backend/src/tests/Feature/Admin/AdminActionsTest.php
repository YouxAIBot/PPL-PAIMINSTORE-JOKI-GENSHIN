<?php

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Filament\Admin\Resources\OrderResource\Pages\EditOrder;
use App\Filament\Admin\Resources\OrderResource\Pages\ListOrders;
use App\Filament\Admin\Resources\PaymentResource\Pages\ListPayments;
use App\Filament\Admin\Resources\UserResource\Pages\ListUsers;
use App\Models\ActivityLog;
use App\Models\JokiCategory;
use App\Models\JokiPackage;
use App\Models\Order;
use App\Models\OrderGameAccount;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Role::findOrCreate('super_admin', 'web');

    $this->admin = User::factory()->create([
        'role' => UserRole::Admin,
        'status' => UserStatus::Active,
    ]);
    $this->admin->assignRole('super_admin');
    $this->actingAs($this->admin);
});

function adminTestPackage(): JokiPackage
{
    $category = JokiCategory::create([
        'name' => 'Artefak',
        'slug' => 'artefak-' . uniqid(),
        'description' => 'Paket uji',
        'is_active' => true,
    ]);

    return JokiPackage::create([
        'category_id' => $category->id,
        'name' => 'Paket Uji',
        'description' => 'Paket uji',
        'price' => 150000,
        'estimated_hours' => 4,
        'is_active' => true,
    ]);
}

function adminTestOrder(JokiPackage $package, OrderStatus $status = OrderStatus::Queued): Order
{
    return Order::create([
        'order_no' => 'ORD-ADM-' . uniqid(),
        'user_id' => User::factory()->create(['role' => UserRole::Customer])->id,
        'package_id' => $package->id,
        'status' => $status,
        'price_snapshot' => $package->price,
        'total_amount' => $package->price,
        'est_hours_snapshot' => $package->estimated_hours,
    ]);
}

it('mengisi started_at saat order mulai dikerjakan', function () {
    $order = adminTestOrder(adminTestPackage());

    Livewire::test(EditOrder::class, ['record' => $order->getKey()])
        ->set('data.status', OrderStatus::InProgress->value)
        ->call('save');

    $order->refresh();
    expect($order->status)->toBe(OrderStatus::InProgress)
        ->and($order->started_at)->not->toBeNull()
        ->and(ActivityLog::where('action', 'order.status.changed')->count())->toBe(1);
});

it('mengisi completed_at dan purge_at tujuh hari saat order selesai', function () {
    $package = adminTestPackage();
    $order = adminTestOrder($package, OrderStatus::InProgress);
    OrderGameAccount::create([
        'order_id' => $order->id,
        'uid' => '801928311',
        'server' => 'asia',
        'credential_encrypted' => ['username' => 'raka', 'password' => 'rahasia'],
    ]);

    Livewire::test(EditOrder::class, ['record' => $order->getKey()])
        ->set('data.status', OrderStatus::Completed->value)
        ->call('save');

    $order->refresh();
    expect($order->status)->toBe(OrderStatus::Completed)
        ->and($order->completed_at)->not->toBeNull()
        ->and($order->gameAccount->purge_at->greaterThan(now()->addDays(6)))->toBeTrue();
});

it('mencatat pembukaan kredensial tanpa menyimpan isi kredensial ke log', function () {
    $order = adminTestOrder(adminTestPackage());
    OrderGameAccount::create([
        'order_id' => $order->id,
        'uid' => '801928311',
        'server' => 'asia',
        'credential_encrypted' => ['username' => 'raka', 'password' => 'rahasia-rahasia'],
    ]);

    Livewire::test(ListOrders::class)
        ->callTableAction('lihatKredensial', $order->getKey());

    $log = ActivityLog::where('action', 'order.credentials.viewed')->first();
    expect($log)->not->toBeNull()
        ->and($log->actor_id)->toBe($this->admin->id)
        ->and(json_encode($log->meta))->not->toContain('rahasia-rahasia');
});

it('verifikasi transfer manual memindahkan order ke antrean', function () {
    $order = adminTestOrder(adminTestPackage(), OrderStatus::PendingPayment);
    $payment = Payment::create([
        'order_id' => $order->id,
        'method' => PaymentMethod::Manual,
        'gateway_ref' => 'MAN-' . uniqid(),
        'amount' => 150000,
        'status' => PaymentStatus::Pending,
    ]);

    Livewire::test(ListPayments::class)
        ->callTableAction('verifikasi', $payment->getKey());

    $payment->refresh();
    $order->refresh();
    expect($payment->status)->toBe(PaymentStatus::Paid)
        ->and($payment->verified_by)->toBe($this->admin->id)
        ->and($order->status)->toBe(OrderStatus::Queued)
        ->and($order->paid_at)->not->toBeNull()
        ->and(ActivityLog::where('action', 'payment.manual.verified')->count())->toBe(1);
});

it('menolak transfer manual dan membatalkan order pending', function () {
    $order = adminTestOrder(adminTestPackage(), OrderStatus::PendingPayment);
    $payment = Payment::create([
        'order_id' => $order->id,
        'method' => PaymentMethod::Manual,
        'gateway_ref' => 'MAN-' . uniqid(),
        'amount' => 150000,
        'status' => PaymentStatus::Pending,
    ]);

    Livewire::test(ListPayments::class)
        ->callTableAction('tolak', $payment->getKey());

    expect($payment->refresh()->status)->toBe(PaymentStatus::Failed)
        ->and($order->refresh()->status)->toBe(OrderStatus::Cancelled)
        ->and(ActivityLog::where('action', 'payment.manual.rejected')->count())->toBe(1);
});

it('refund menandai pembayaran dan membatalkan order', function () {
    $order = adminTestOrder(adminTestPackage());
    $payment = Payment::create([
        'order_id' => $order->id,
        'method' => PaymentMethod::Manual,
        'gateway_ref' => 'MAN-' . uniqid(),
        'amount' => 150000,
        'status' => PaymentStatus::Paid,
        'paid_at' => now(),
    ]);

    Livewire::test(ListPayments::class)
        ->callTableAction('refund', $payment->getKey(), data: ['refunded_amount' => 150000]);

    $payment->refresh();
    $order->refresh();
    expect($payment->status)->toBe(PaymentStatus::Refunded)
        ->and((float) $payment->refunded_amount)->toBe(150000.0)
        ->and($payment->refunded_at)->not->toBeNull()
        ->and($order->status)->toBe(OrderStatus::Cancelled)
        ->and(ActivityLog::where('action', 'payment.refunded')->count())->toBe(1);
});

it('menolak jumlah refund di atas nilai pembayaran', function () {
    $order = adminTestOrder(adminTestPackage());
    $payment = Payment::create([
        'order_id' => $order->id,
        'method' => PaymentMethod::Manual,
        'gateway_ref' => 'MAN-' . uniqid(),
        'amount' => 150000,
        'status' => PaymentStatus::Paid,
    ]);

    Livewire::test(ListPayments::class)
        ->callTableAction('refund', $payment->getKey(), data: ['refunded_amount' => 150001]);

    expect($payment->refresh()->status)->toBe(PaymentStatus::Paid)
        ->and($order->refresh()->status)->toBe(OrderStatus::Queued);
});

it('blokir pengguna mencabut semua token dan mencatat audit', function () {
    $user = User::factory()->create([
        'role' => UserRole::Customer,
        'status' => UserStatus::Active,
    ]);
    $user->createToken('mobile')->plainTextToken;

    Livewire::test(ListUsers::class)
        ->callTableAction('blokir', $user->getKey());

    $user->refresh();
    expect($user->status)->toBe(UserStatus::Banned)
        ->and($user->tokens()->count())->toBe(0)
        ->and(ActivityLog::where('action', 'user.blocked')->count())->toBe(1);
});

it('membuka blokir pengguna dan mencatat audit', function () {
    $user = User::factory()->create([
        'role' => UserRole::Customer,
        'status' => UserStatus::Banned,
    ]);

    Livewire::test(ListUsers::class)
        ->callTableAction('bukaBlokir', $user->getKey());

    expect($user->refresh()->status)->toBe(UserStatus::Active)
        ->and(ActivityLog::where('action', 'user.unblocked')->count())->toBe(1);
});

it('reset password mengganti password lama dan mencabut token', function () {
    $user = User::factory()->create([
        'role' => UserRole::Customer,
        'status' => UserStatus::Active,
    ]);
    $user->createToken('mobile')->plainTextToken;

    Livewire::test(ListUsers::class)
        ->callTableAction('resetPassword', $user->getKey(), data: [
            'password' => 'NewPassword123!',
            'password_confirmation' => 'NewPassword123!',
        ]);

    $user->refresh();
    expect(Hash::check('NewPassword123!', $user->password))->toBeTrue()
        ->and($user->tokens()->count())->toBe(0)
        ->and(ActivityLog::where('action', 'user.password.reset')->count())->toBe(1);
});
