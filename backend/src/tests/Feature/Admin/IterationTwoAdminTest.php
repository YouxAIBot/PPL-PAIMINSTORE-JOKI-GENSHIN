<?php

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Filament\Admin\Resources\ConversationResource;
use App\Filament\Admin\Resources\ConversationResource\Pages\EditConversation;
use App\Filament\Admin\Resources\ConversationResource\RelationManagers\MessagesRelationManager;
use App\Filament\Admin\Resources\PaymentResource\Pages\ListPayments;
use App\Models\Conversation;
use App\Models\JokiCategory;
use App\Models\JokiPackage;
use App\Models\Message;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Role::findOrCreate('super_admin', 'web');
    $this->admin = User::factory()->create(['role' => UserRole::Admin, 'status' => UserStatus::Active]);
    $this->admin->assignRole('super_admin');
    $this->actingAs($this->admin);
});

function iterationTwoOrder(): Order
{
    $category = JokiCategory::create(['name' => 'Uji', 'slug' => 'uji-' . uniqid(), 'description' => 'Uji', 'is_active' => true]);
    $package = JokiPackage::create(['category_id' => $category->id, 'name' => 'Paket Uji', 'description' => 'Uji', 'price' => 100000, 'estimated_hours' => 2, 'is_active' => true]);

    return Order::create([
        'order_no' => 'ORD-I2-' . uniqid(),
        'user_id' => User::factory()->create(['role' => UserRole::Customer])->id,
        'package_id' => $package->id,
        'status' => OrderStatus::PendingPayment,
        'price_snapshot' => $package->price,
        'total_amount' => $package->price,
        'est_hours_snapshot' => $package->estimated_hours,
    ]);
}

function iterationTwoPayment(Order $order, PaymentMethod $method = PaymentMethod::Manual): Payment
{
    return Payment::create([
        'order_id' => $order->id,
        'method' => $method,
        'gateway_ref' => strtoupper($method->value) . '-I2-' . uniqid(),
        'amount' => $order->total_amount,
        'status' => PaymentStatus::Paid,
        'paid_at' => now(),
    ]);
}

it('mendaftarkan relation manager riwayat chat di resource percakapan', function () {
    expect(ConversationResource::getRelations())->toContain(MessagesRelationManager::class);
});

it('menandai pesan pengguna sudah dibaca saat admin membuka inbox', function () {
    $conversation = Conversation::create(['user_id' => User::factory()->create(['role' => UserRole::Customer])->id]);
    $conversation->update(['admin_unread' => 1]);
    $message = Message::create([
        'conversation_id' => $conversation->id,
        'sender_id' => $conversation->user_id,
        'body' => 'Butuh bantuan',
    ]);

    Livewire::test(MessagesRelationManager::class, [
        'ownerRecord' => $conversation,
        'pageClass' => EditConversation::class,
    ])->assertSuccessful();

    expect($message->refresh()->read_at)->not->toBeNull()
        ->and($conversation->refresh()->admin_unread)->toBe(0);
});

it('membalas chat dari admin dan menaikkan unread pengguna', function () {
    $conversation = Conversation::create(['user_id' => User::factory()->create(['role' => UserRole::Customer])->id]);

    Livewire::test(MessagesRelationManager::class, [
        'ownerRecord' => $conversation,
        'pageClass' => EditConversation::class,
    ])->callTableAction('create', data: ['body' => 'Halo, ada yang bisa dibantu?']);

    $message = Message::where('conversation_id', $conversation->id)->first();

    expect($message)->not->toBeNull()
        ->and($message->sender_id)->toBe($this->admin->id)
        ->and($conversation->refresh()->user_unread)->toBe(1)
        ->and($conversation->last_message_at)->not->toBeNull();
});

it('memproses refund sebagian lalu refund penuh tanpa melebihi nilai pembayaran', function () {
    $order = iterationTwoOrder();
    $payment = iterationTwoPayment($order);

    Livewire::test(ListPayments::class)
        ->callTableAction('refund', $payment->getKey(), data: ['refunded_amount' => 50000]);

    expect($payment->refresh()->status)->toBe(PaymentStatus::Paid)
        ->and((float) $payment->refunded_amount)->toBe(50000.0)
        ->and($order->refresh()->status)->toBe(OrderStatus::PendingPayment);

    Livewire::test(ListPayments::class)
        ->callTableAction('refund', $payment->getKey(), data: ['refunded_amount' => 50000]);

    expect($payment->refresh()->status)->toBe(PaymentStatus::Refunded)
        ->and((float) $payment->refunded_amount)->toBe(100000.0)
        ->and($order->refresh()->status)->toBe(OrderStatus::Cancelled);
});

it('memanggil API refund Midtrans untuk pembayaran gateway', function () {
    config([
        'services.midtrans.server_key' => 'server-key-test',
        'services.midtrans.is_production' => false,
    ]);
    Http::fake([
        'api.sandbox.midtrans.com/*' => Http::response(['status_code' => '200', 'status_message' => 'Success'], 200),
    ]);

    $order = iterationTwoOrder();
    $payment = iterationTwoPayment($order, PaymentMethod::Gateway);

    Livewire::test(ListPayments::class)
        ->callTableAction('refund', $payment->getKey(), data: ['refunded_amount' => 100000]);

    Http::assertSent(fn ($request): bool => str_contains($request->url(), '/v2/' . $payment->gateway_ref . '/refund')
        && (int) $request['amount'] === 100000);

    expect($payment->refresh()->status)->toBe(PaymentStatus::Refunded)
        ->and($order->refresh()->status)->toBe(OrderStatus::Cancelled);
});

it('tidak mengubah status saat API refund Midtrans gagal', function () {
    config([
        'services.midtrans.server_key' => 'server-key-test',
        'services.midtrans.is_production' => false,
    ]);
    Http::fake([
        'api.sandbox.midtrans.com/*' => Http::response(['status_code' => '202', 'status_message' => 'Refund ditolak'], 200),
    ]);

    $order = iterationTwoOrder();
    $payment = iterationTwoPayment($order, PaymentMethod::Gateway);

    Livewire::test(ListPayments::class)
        ->callTableAction('refund', $payment->getKey(), data: ['refunded_amount' => 100000]);

    expect($payment->refresh()->status)->toBe(PaymentStatus::Paid)
        ->and($order->refresh()->status)->toBe(OrderStatus::PendingPayment);
});

it('menyimpan URL bukti transfer pada pembayaran pending manual', function () {
    $order = iterationTwoOrder();
    $payment = Payment::create([
        'order_id' => $order->id,
        'method' => PaymentMethod::Manual,
        'gateway_ref' => 'MAN-I2-' . uniqid(),
        'amount' => 100000,
        'status' => PaymentStatus::Pending,
        'proof_url' => 'payments/proofs/example.jpg',
    ]);

    expect($payment->refresh()->proof_url)->toBe('payments/proofs/example.jpg')
        ->and($order->payments()->count())->toBe(1);
});
