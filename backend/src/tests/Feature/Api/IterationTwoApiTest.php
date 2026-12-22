<?php

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Conversation;
use App\Models\JokiPackage;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create();
    Sanctum::actingAs($this->user);
    $this->seed(CatalogSeeder::class);
});

function iterationTwoApiOrder(User $user, array $attributes = []): Order
{
    $package = JokiPackage::query()->firstOrFail();

    return Order::create(array_merge([
        'order_no' => 'PMS-TEST-'.Str::upper(Str::random(8)),
        'user_id' => $user->id,
        'package_id' => $package->id,
        'status' => OrderStatus::PendingPayment,
        'price_snapshot' => $package->price,
        'total_amount' => $package->price,
        'est_hours_snapshot' => $package->estimated_hours,
    ], $attributes));
}

function iterationTwoJpeg(string $name = 'bukti.jpg'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, base64_decode('/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////2wBDAf//////////////////////////////////////////////////////////////////////////////////////wAARCAABAAEDASIAAhEBAxEB/8QAFQABAQAAAAAAAAAAAAAAAAAAAAb/xAAUEAEAAAAAAAAAAAAAAAAAAAAA/9oADAMBAAIQAxAAAAF//8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABBQJ//8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAgBAwEBPwF//8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAgBAgEBPwF//8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQAGPwJ//8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPyF//9k='));
}

it('membuat pesan chat dan menaikkan admin_unread', function () {
    $this->postJson('/api/v1/chat/messages', ['body' => 'Halo admin'])
        ->assertCreated()
        ->assertJsonPath('data.body', 'Halo admin')
        ->assertJsonPath('data.sender', 'user')
        ->assertJsonPath('data.order_no', null);

    $this->assertDatabaseHas('conversations', [
        'user_id' => $this->user->id,
        'admin_unread' => 1,
    ]);
});

it('menerima pesan chat hanya gambar', function () {
    Storage::fake('public');

    $image = iterationTwoJpeg('chat.jpg');
    $this->post('/api/v1/chat/messages', [
        'attachment' => $image,
    ])->assertCreated()->assertJsonPath('data.body', '');

    expect(Storage::disk('public')->allFiles('chat'))->toHaveCount(1);
});

it('menolak pesan chat kosong dan order milik pengguna lain', function () {
    $this->postJson('/api/v1/chat/messages', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('body');

    $otherOrder = iterationTwoApiOrder(User::factory()->create());

    $this->postJson('/api/v1/chat/messages', ['body' => 'Halo', 'order_no' => $otherOrder->order_no])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('order_no');
});

it('mengembalikan pesan chat dengan after_id dan menandai dibaca', function () {
    $conversation = Conversation::create(['user_id' => $this->user->id]);
    $otherUser = User::factory()->create();
    $first = $conversation->messages()->create(['sender_id' => $this->user->id, 'body' => 'satu']);
    $second = $conversation->messages()->create(['sender_id' => $otherUser->id, 'body' => 'dua']);
    $conversation->update(['user_unread' => 1]);

    $this->getJson('/api/v1/chat/messages?after_id='.$first->id)
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $second->id)
        ->assertJsonPath('data.0.sender', 'admin');

    $this->getJson('/api/v1/chat/unread-count')
        ->assertOk()
        ->assertJsonPath('data.count', 1);

    $this->postJson('/api/v1/chat/read')->assertOk();

    expect($second->fresh()->read_at)->not->toBeNull()
        ->and($conversation->fresh()->user_unread)->toBe(0);
});

it('menampilkan dan menandai notifikasi milik pengguna', function () {
    $notificationId = (string) Str::uuid();
    DB::table('notifications')->insert([
        'id' => $notificationId,
        'type' => 'App\\Notifications\\OrderStatusNotification',
        'notifiable_type' => User::class,
        'notifiable_id' => $this->user->id,
        'data' => json_encode([
            'title' => 'Pembayaran diterima',
            'body' => 'Pesanan sudah masuk antrean.',
            'order_no' => 'PMS-TEST-1',
        ]),
        'read_at' => null,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->getJson('/api/v1/notifications')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.title', 'Pembayaran diterima')
        ->assertJsonPath('data.0.order_no', 'PMS-TEST-1');

    $this->getJson('/api/v1/notifications/unread-count')
        ->assertOk()
        ->assertJsonPath('data.count', 1);

    $this->postJson('/api/v1/notifications/'.$notificationId.'/read')->assertOk();

    $this->getJson('/api/v1/notifications/unread-count')
        ->assertOk()
        ->assertJsonPath('data.count', 0);
});

it('menandai semua notifikasi dibaca', function () {
    foreach ([1, 2] as $i) {
        DB::table('notifications')->insert([
            'id' => (string) Str::uuid(),
            'type' => 'App\\Notifications\\OrderStatusNotification',
            'notifiable_type' => User::class,
            'notifiable_id' => $this->user->id,
            'data' => json_encode(['title' => 'Notif '.$i, 'body' => 'Isi', 'order_no' => null]),
            'read_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    $this->postJson('/api/v1/notifications/read-all')->assertOk();
    expect($this->user->unreadNotifications()->count())->toBe(0);
});

it('menampilkan info transfer manual dari konfigurasi', function () {
    config([
        'services.manual_transfer.bank_name' => 'BCA',
        'services.manual_transfer.account_number' => '1234567890',
        'services.manual_transfer.account_name' => 'Paiminstore',
    ]);

    $this->getJson('/api/v1/payments/manual-info')
        ->assertOk()
        ->assertJsonPath('data.bank_name', 'BCA')
        ->assertJsonPath('data.account_number', '1234567890')
        ->assertJsonPath('data.account_name', 'Paiminstore');
});

it('mengunggah bukti transfer manual', function () {
    Storage::fake('public');
    $order = iterationTwoApiOrder($this->user);

    $this->post('/api/v1/orders/'.$order->order_no.'/payments/manual', [
        'proof' => iterationTwoJpeg('bukti.jpg'),
    ])->assertCreated()->assertJsonPath('data.status', 'pending');

    $payment = Payment::query()->where('order_id', $order->id)->firstOrFail();
    expect($payment->method)->toBe(PaymentMethod::Manual)
        ->and($payment->status)->toBe(PaymentStatus::Pending)
        ->and($payment->proof_url)->not->toBeNull()
        ->and(Storage::disk('public')->allFiles('payments/proofs'))->toHaveCount(1);
});

it('menolak bukti transfer ganda, order orang lain, dan order tidak pending', function () {
    Storage::fake('public');
    $order = iterationTwoApiOrder($this->user);
    Payment::create([
        'order_id' => $order->id,
        'method' => PaymentMethod::Manual,
        'gateway_ref' => 'MANUAL-EXISTING',
        'amount' => $order->total_amount,
        'status' => PaymentStatus::Pending,
    ]);

    $this->post('/api/v1/orders/'.$order->order_no.'/payments/manual', [
        'proof' => iterationTwoJpeg('bukti.jpg'),
    ])->assertUnprocessable()->assertJsonValidationErrors('proof');

    $otherOrder = iterationTwoApiOrder(User::factory()->create());
    $this->post('/api/v1/orders/'.$otherOrder->order_no.'/payments/manual', [
        'proof' => iterationTwoJpeg('bukti.jpg'),
    ])->assertNotFound();

    $paidOrder = iterationTwoApiOrder($this->user, ['status' => OrderStatus::Queued]);
    $this->post('/api/v1/orders/'.$paidOrder->order_no.'/payments/manual', [
        'proof' => iterationTwoJpeg('bukti.jpg'),
    ])->assertUnprocessable()->assertJsonValidationErrors('order');
});

it('membuat order dengan kredensial terenkripsi dan hanya menampilkan order sendiri', function () {
    $package = JokiPackage::query()->firstOrFail();

    $response = $this->postJson('/api/v1/orders', [
        'package_id' => $package->id,
        'uid' => '819204512',
        'server' => 'asia',
        'username' => 'akun_genshin',
        'password' => 'rahasia 123',
    ])->assertCreated()
        ->assertJsonPath('data.uid', '819204512')
        ->assertJsonPath('data.server', 'asia')
        ->assertJsonPath('data.payment', null);

    $response->assertJsonMissingPath('data.credential_encrypted');

    $order = Order::query()->where('order_no', $response->json('data.order_no'))->firstOrFail();
    $raw = (string) DB::table('order_game_accounts')->where('order_id', $order->id)->value('credential_encrypted');
    expect($raw)->not->toContain('rahasia 123')
        ->and($order->gameAccount->credential_encrypted)->toBe([
            'username' => 'akun_genshin',
            'password' => 'rahasia 123',
        ]);

    iterationTwoApiOrder(User::factory()->create());

    $this->getJson('/api/v1/orders')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/orders/'.$order->order_no)->assertOk()->assertJsonPath('data.order_no', $order->order_no);
    $this->getJson('/api/v1/orders/'.iterationTwoApiOrder(User::factory()->create())->order_no)->assertNotFound();
});

it('menerima payload order dari aplikasi mobile dan menyimpan kredensial', function () {
    $package = JokiPackage::query()->firstOrFail();

    $response = $this->postJson('/api/v1/orders', [
        'package_id' => $package->id,
        'uid' => '819204512',
        'server' => 'asia',
        'game_username' => 'akun_mobile',
        'game_password' => 'rahasia mobile',
        'accept_disclaimer' => 1,
        'notes' => 'catatan mobile',
    ])->assertCreated();

    $order = Order::query()->where('order_no', $response->json('data.order_no'))->firstOrFail();
    expect($order->customer_notes)->toBe('catatan mobile')
        ->and($order->gameAccount->credential_encrypted)->toBe([
            'username' => 'akun_mobile',
            'password' => 'rahasia mobile',
        ]);
});

it('menampilkan posisi antrean hanya untuk order sendiri', function () {
    $first = iterationTwoApiOrder($this->user, [
        'status' => OrderStatus::Queued,
        'paid_at' => now()->subMinutes(5),
    ]);
    $second = iterationTwoApiOrder($this->user, [
        'status' => OrderStatus::Queued,
        'paid_at' => now(),
    ]);

    $this->getJson('/api/v1/orders/'.$second->order_no.'/queue')
        ->assertOk()
        ->assertJsonPath('data.status', 'queued')
        ->assertJsonPath('data.position', 2)
        ->assertJsonPath('data.orders_ahead', 1);

    $this->getJson('/api/v1/orders/'.$first->order_no.'/queue')
        ->assertOk()
        ->assertJsonPath('data.position', 1);

    $other = iterationTwoApiOrder(User::factory()->create());
    $this->getJson('/api/v1/orders/'.$other->order_no.'/queue')->assertNotFound();
});

it('membuat transaksi Midtrans Snap dan membaca status pembayaran', function () {
    Cache::flush();
    config([
        'services.midtrans.server_key' => 'server-key',
        'services.midtrans.client_key' => 'client-key',
        'services.midtrans.is_production' => false,
    ]);
    Http::fake([
        'app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
            'token' => 'snap-token',
            'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/snap-token',
        ], 201),
    ]);
    $order = iterationTwoApiOrder($this->user);

    $this->postJson('/api/v1/orders/'.$order->order_no.'/payments/gateway')
        ->assertCreated()
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.snap_token', 'snap-token')
        ->assertJsonPath('data.redirect_url', 'https://app.sandbox.midtrans.com/snap/v2/vtweb/snap-token');

    $payment = $order->payments()->firstOrFail();
    expect(str_starts_with($payment->gateway_ref, $order->order_no.'-'))->toBeTrue();

    $this->assertDatabaseHas('payments', [
        'order_id' => $order->id,
        'method' => PaymentMethod::Gateway->value,
        'status' => PaymentStatus::Pending->value,
    ]);

    // Membuka halaman pembayaran lagi memakai token yang sama, bukan transaksi baru.
    $this->postJson('/api/v1/orders/'.$order->order_no.'/payments/gateway')
        ->assertCreated()
        ->assertJsonPath('data.snap_token', 'snap-token');
    Http::assertSentCount(1);

    $this->getJson('/api/v1/orders/'.$order->order_no.'/payment')
        ->assertOk()
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.order_status', 'pending_payment');

    $other = iterationTwoApiOrder(User::factory()->create());
    $this->postJson('/api/v1/orders/'.$other->order_no.'/payments/gateway')->assertNotFound();
});

it('menolak Snap duplikat dengan pesan transaksi masih aktif', function () {
    Cache::flush();
    config([
        'services.midtrans.server_key' => 'server-key',
        'services.midtrans.client_key' => 'client-key',
        'services.midtrans.is_production' => false,
    ]);
    Http::fake([
        'app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([], 406),
    ]);
    $order = iterationTwoApiOrder($this->user);

    $this->postJson('/api/v1/orders/'.$order->order_no.'/payments/gateway')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('payment');
});

it('menolak transaksi gateway saat Midtrans belum dikonfigurasi', function () {
    config([
        'services.midtrans.server_key' => '',
        'services.midtrans.client_key' => '',
    ]);
    $order = iterationTwoApiOrder($this->user);

    $this->postJson('/api/v1/orders/'.$order->order_no.'/payments/gateway')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('payment');
});

it('membuat tautan invoice bertanda tangan untuk order lunas', function () {
    $order = iterationTwoApiOrder($this->user, [
        'status' => OrderStatus::Queued,
        'paid_at' => now(),
    ]);
    Payment::create([
        'order_id' => $order->id,
        'method' => PaymentMethod::Manual,
        'gateway_ref' => 'MANUAL-INVOICE',
        'amount' => $order->total_amount,
        'status' => PaymentStatus::Paid,
    ]);

    $url = $this->getJson('/api/v1/orders/'.$order->order_no.'/invoice-link')
        ->assertOk()
        ->json('data.url');

    expect($url)->toContain('signature=');

    $response = $this->get($url)->assertOk();
    expect($response->headers->get('content-type'))->toBe('application/pdf')
        ->and($response->getContent())->toStartWith('%PDF-1.4');
});

it('menolak invoice untuk order belum lunas dan order orang lain', function () {
    $unpaid = iterationTwoApiOrder($this->user);
    $this->getJson('/api/v1/orders/'.$unpaid->order_no.'/invoice-link')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('order');

    $paid = iterationTwoApiOrder($this->user, ['status' => OrderStatus::Queued, 'paid_at' => now()]);
    Payment::create([
        'order_id' => $paid->id,
        'method' => PaymentMethod::Manual,
        'gateway_ref' => 'MANUAL-INVOICE-2',
        'amount' => $paid->total_amount,
        'status' => PaymentStatus::Paid,
    ]);

    $other = User::factory()->create();
    Sanctum::actingAs($other);
    $this->getJson('/api/v1/orders/'.$paid->order_no.'/invoice-link')->assertNotFound();
});

it('menyimpan dan menghapus token perangkat pengguna', function () {
    $this->postJson('/api/v1/me/device-tokens', [
        'token' => 'device-token-test-1',
        'platform' => 'android',
    ])->assertCreated();

    $this->assertDatabaseHas('device_tokens', [
        'user_id' => $this->user->id,
        'token' => 'device-token-test-1',
        'platform' => 'android',
    ]);

    $this->deleteJson('/api/v1/me/device-tokens/device-token-test-1')->assertOk();

    $this->assertDatabaseMissing('device_tokens', [
        'user_id' => $this->user->id,
        'token' => 'device-token-test-1',
    ]);
});

it('estimasi antrean menjumlahkan jam order di depan dibagi booster aktif', function () {
    User::factory()->count(2)->create(['role' => 'booster', 'status' => 'active']);
    $ahead = ['status' => OrderStatus::Queued, 'paid_at' => now()->subHours(2)];
    iterationTwoApiOrder(User::factory()->create(), ['est_hours_snapshot' => 10] + $ahead);
    iterationTwoApiOrder(User::factory()->create(), ['est_hours_snapshot' => 5] + $ahead);
    $mine = iterationTwoApiOrder($this->user, ['status' => OrderStatus::Queued, 'paid_at' => now(), 'est_hours_snapshot' => 99]);

    $this->getJson("/api/v1/orders/{$mine->order_no}/queue")
        ->assertJsonPath('data.orders_ahead', 2)
        ->assertJsonPath('data.estimate_hours', 8);
});
