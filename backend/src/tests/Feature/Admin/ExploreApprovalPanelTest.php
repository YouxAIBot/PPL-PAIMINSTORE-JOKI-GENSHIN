<?php

use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Filament\Admin\Resources\ConversationResource\Pages\EditConversation;
use App\Filament\Admin\Resources\ConversationResource\RelationManagers\MessagesRelationManager;
use App\Filament\Admin\Resources\OrderResource\Pages\ListOrders;
use App\Models\Conversation;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Role::findOrCreate('super_admin', 'web');
    $admin = User::factory()->create(['role' => UserRole::Admin, 'status' => UserStatus::Active]);
    $admin->assignRole('super_admin');
    $this->actingAs($admin);

    $customer = User::factory()->create(['role' => UserRole::Customer]);
    $this->order = Order::create([
        'order_no' => 'PMS-UJI-1', 'user_id' => $customer->id, 'service_name' => 'Explore Mondstadt (Per Daerah)',
        'explore_mode' => 'area', 'requires_approval' => true, 'status' => OrderStatus::PendingPayment,
        'price_snapshot' => 35000, 'total_amount' => 35000, 'est_hours_snapshot' => 12,
    ]);
    $this->order->exploreItems()->create(['area_name' => 'Starfell Valley', 'mode' => 'area', 'price' => 35000]);
    $this->conversation = Conversation::create(['user_id' => $customer->id]);
    $this->message = $this->conversation->messages()->create([
        'sender_id' => $customer->id, 'order_id' => $this->order->id, 'body' => 'Halo admin, saya pesan',
    ]);
});

function chatTable($test)
{
    return Livewire::test(MessagesRelationManager::class, [
        'ownerRecord' => $test->conversation,
        'pageClass' => EditConversation::class,
    ]);
}

it('admin menyetujui pesanan Explore langsung dari chat', function () {
    chatTable($this)
        ->mountTableAction('setujuiExplore', $this->message)
        ->assertTableActionDataSet(['total' => 35000])
        ->setTableActionData(['total' => 40000])
        ->callMountedTableAction()
        ->assertHasNoTableActionErrors()
        ->assertTableActionHidden('setujuiExplore', $this->message);

    expect($this->order->refresh()->approved_at)->not->toBeNull()
        ->and((int) $this->order->total_amount)->toBe(40000)
        ->and($this->conversation->messages()->where('type', 'payment_request')->count())->toBe(1);
});

it('admin menolak pesanan Explore langsung dari chat', function () {
    chatTable($this)->callTableAction('tolakExplore', $this->message, data: ['reason' => 'Progres di atas 60%']);

    expect($this->order->refresh()->status)->toBe(OrderStatus::Cancelled);
});

it('pesanan yang menunggu terlihat di menu, dashboard, dan daftar order', function () {
    $this->get('/admin')->assertOk()->assertSee('Semua Order (1 menunggu)')->assertSee('PMS-UJI-1')->assertSee('Setujui Pesanan');

    Livewire::test(ListOrders::class)->callTableAction('setujuiExplore', $this->order, data: ['total' => 35000]);

    expect($this->order->refresh()->approved_at)->not->toBeNull();
    $this->get('/admin')->assertDontSee('menunggu)')->assertDontSee('Setujui Pesanan');
});
