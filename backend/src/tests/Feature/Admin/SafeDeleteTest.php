<?php

use App\Enums\GameServer;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Filament\Admin\Resources\JokiPackageResource\Pages\ListJokiPackages;
use App\Filament\Admin\Resources\OrderResource\Pages\EditOrder;
use App\Filament\Admin\Resources\UserResource\Pages\ListUsers;
use App\Models\ActivityLog;
use App\Models\Conversation;
use App\Models\JokiCategory;
use App\Models\Order;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Tables\Actions\DeleteBulkAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Role::findOrCreate('super_admin', 'web');
    $admin = User::factory()->create(['role' => UserRole::Admin, 'status' => UserStatus::Active]);
    $admin->assignRole('super_admin');
    $this->actingAs($admin);

    $this->customer = User::factory()->create(['role' => UserRole::Customer]);
    $this->package = JokiCategory::create(['name' => 'Quest', 'slug' => 'quest'])
        ->packages()->create(['name' => 'Archon', 'price' => 50000, 'estimated_hours' => 5]);
    $this->order = Order::create([
        'order_no' => 'PMS-HAPUS-1', 'user_id' => $this->customer->id, 'package_id' => $this->package->id,
        'status' => OrderStatus::PendingPayment, 'price_snapshot' => 50000, 'total_amount' => 50000, 'est_hours_snapshot' => 5,
    ]);
    $this->order->gameAccount()->create([
        'uid' => '800000001', 'server' => GameServer::cases()[0], 'credential_encrypted' => ['username' => 'a', 'password' => 'b'],
    ]);
    $this->order->exploreItems()->create(['area_name' => 'Starfell Valley', 'mode' => 'area', 'price' => 50000]);
    $this->message = Conversation::create(['user_id' => $this->customer->id])->messages()->create([
        'sender_id' => $this->customer->id, 'order_id' => $this->order->id, 'body' => 'Halo admin',
    ]);
});

function bayar(Order $order, PaymentStatus $status): void
{
    $order->payments()->create([
        'method' => PaymentMethod::Manual, 'gateway_ref' => 'M-'.$status->value, 'amount' => 50000, 'status' => $status,
    ]);
}

it('menghapus pesanan yang belum dibayar beserta data akunnya, chat tetap ada', function () {
    bayar($this->order, PaymentStatus::Failed);

    Livewire::test(EditOrder::class, ['record' => $this->order->id])
        ->callAction(DeleteAction::class)
        ->assertHasNoActionErrors();

    $this->assertDatabaseEmpty('orders');
    $this->assertDatabaseEmpty('order_game_accounts');
    $this->assertDatabaseEmpty('order_explore_items');
    $this->assertDatabaseEmpty('payments');
    expect($this->message->refresh()->order_id)->toBeNull()
        ->and($this->message->body)->toBe('Halo admin')
        ->and(ActivityLog::where('action', 'order.deleted')->count())->toBe(1);
});

it('menolak menghapus pesanan yang sudah atau sedang dibayar', function (PaymentStatus $status) {
    bayar($this->order, $status);

    Livewire::test(EditOrder::class, ['record' => $this->order->id])
        ->callAction(DeleteAction::class)
        ->assertNotified('Tidak bisa dihapus');

    expect(Order::count())->toBe(1)->and($this->order->gameAccount()->exists())->toBeTrue();
})->with([PaymentStatus::Pending, PaymentStatus::Paid, PaymentStatus::Refunded]);

it('menolak menghapus paket yang sudah dipesan dan pengguna yang punya pesanan', function () {
    Livewire::test(ListJokiPackages::class)
        ->callTableAction('delete', $this->package)
        ->assertNotified('Tidak bisa dihapus');
    Livewire::test(ListJokiPackages::class)
        ->callTableBulkAction(DeleteBulkAction::class, [$this->package])
        ->assertNotified('Tidak bisa dihapus');
    Livewire::test(ListUsers::class)
        ->callTableAction('delete', $this->customer)
        ->assertNotified('Tidak bisa dihapus');

    expect($this->package->fresh())->not->toBeNull()->and($this->customer->fresh())->not->toBeNull();
});

it('pengguna dan paket yang belum dipakai tetap bisa dihapus', function () {
    $user = User::factory()->create(['role' => UserRole::Customer]);
    Conversation::create(['user_id' => $user->id]);
    $package = $this->package->category->packages()->create(['name' => 'Baru', 'price' => 1000, 'estimated_hours' => 1]);

    Livewire::test(ListUsers::class)->callTableAction('delete', $user);
    Livewire::test(ListJokiPackages::class)->callTableBulkAction(DeleteBulkAction::class, [$package]);

    expect($user->fresh())->toBeNull()->and($package->fresh())->toBeNull();
});
