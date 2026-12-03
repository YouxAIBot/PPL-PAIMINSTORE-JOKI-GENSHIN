<?php

use App\Enums\GameServer;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Filament\Admin\Resources\ConversationResource\Pages\EditConversation;
use App\Filament\Admin\Resources\ConversationResource\RelationManagers\MessagesRelationManager;
use App\Models\Conversation;
use App\Models\JokiCategory;
use App\Models\JokiPackage;
use App\Models\Order;
use App\Models\OrderGameAccount;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\ChatMessageNotification;
use App\Notifications\OrderStatusNotification;
use App\Services\Storage\R2Storage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function operationsOrder(): Order
{
    $category = JokiCategory::create([
        'name' => 'Operasional',
        'slug' => 'operasional-'.uniqid(),
        'description' => 'Uji operasional',
        'is_active' => true,
    ]);
    $package = JokiPackage::create([
        'category_id' => $category->id,
        'name' => 'Paket Operasional',
        'description' => 'Uji',
        'price' => 100000,
        'estimated_hours' => 2,
        'is_active' => true,
    ]);

    return Order::create([
        'order_no' => 'OPS-'.uniqid(),
        'user_id' => User::factory()->create(['role' => UserRole::Customer])->id,
        'package_id' => $package->id,
        'status' => OrderStatus::PendingPayment,
        'price_snapshot' => $package->price,
        'total_amount' => $package->price,
        'est_hours_snapshot' => $package->estimated_hours,
    ]);
}

it('membatalkan order pending yang lebih tua dari 24 jam', function () {
    $order = operationsOrder();
    $payment = Payment::create([
        'order_id' => $order->id,
        'method' => PaymentMethod::Manual,
        'gateway_ref' => 'MANUAL-OPS-'.uniqid(),
        'amount' => $order->total_amount,
        'status' => PaymentStatus::Pending,
    ]);
    $order->forceFill(['created_at' => now()->subHours(25)])->save();

    $this->artisan('orders:cancel-expired')->assertExitCode(0);

    expect($order->refresh()->status)->toBe(OrderStatus::Cancelled)
        ->and($order->cancel_reason)->toBe('Pembayaran tidak diselesaikan dalam 24 jam')
        ->and($payment->refresh()->status)->toBe(PaymentStatus::Failed)
        ->and($order->user->notifications()->where('type', OrderStatusNotification::class)->count())->toBe(1);
});

it('tidak membatalkan order pending yang masih baru', function () {
    $order = operationsOrder();

    $this->artisan('orders:cancel-expired')->assertExitCode(0);

    expect($order->refresh()->status)->toBe(OrderStatus::PendingPayment);
});

it('menghapus kredensial game yang sudah melewati purge_at', function () {
    $order = operationsOrder();
    $account = OrderGameAccount::create([
        'order_id' => $order->id,
        'uid' => '12345',
        'server' => GameServer::Asia,
        'credential_encrypted' => ['username' => 'user', 'password' => 'secret'],
        'purge_at' => now()->subDay(),
    ]);

    $this->artisan('orders:purge-credentials')->assertExitCode(0);

    expect($account->refresh()->credential_encrypted)->toBeNull();
});

it('mengirim notifikasi pesan admin ke pengguna', function () {
    Notification::fake();
    Role::findOrCreate('super_admin', 'web');
    $admin = User::factory()->create(['role' => UserRole::Admin, 'status' => UserStatus::Active]);
    $admin->assignRole('super_admin');
    $this->actingAs($admin);

    $conversation = Conversation::create([
        'user_id' => User::factory()->create(['role' => UserRole::Customer])->id,
    ]);

    Livewire::test(MessagesRelationManager::class, [
        'ownerRecord' => $conversation,
        'pageClass' => EditConversation::class,
    ])->callTableAction('create', data: ['body' => 'Pesanan sedang diproses.']);

    Notification::assertSentTo(
        $conversation->user,
        ChatMessageNotification::class,
        fn (ChatMessageNotification $notification): bool => $notification->toDatabase($conversation->user)['body'] === 'Pesanan sedang diproses.',
    );
});

it('mengunggah lampiran ke R2 memakai signature S3 saat kredensial tersedia', function () {
    config([
        'services.r2.account_id' => 'account-test',
        'services.r2.access_key_id' => 'access-test',
        'services.r2.secret_access_key' => 'secret-test',
        'services.r2.bucket' => 'bucket-test',
        'services.r2.public_url' => 'https://cdn.example.test',
    ]);
    Http::fake(['*' => Http::response('', 200)]);

    $file = UploadedFile::fake()->createWithContent('proof.jpg', 'bukti');
    $key = app(R2Storage::class)->store($file, 'payments/proofs');

    expect($key)->toStartWith('payments/proofs/')
        ->and(app(R2Storage::class)->url($key))->toStartWith('https://cdn.example.test/');

    Http::assertSent(fn ($request): bool => $request->method() === 'PUT'
        && str_contains($request->url(), '/bucket-test/payments/proofs/')
        && str_contains($request->header('Authorization')[0] ?? '', 'AWS4-HMAC-SHA256'));
});
