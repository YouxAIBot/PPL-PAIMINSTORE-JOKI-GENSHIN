<?php

use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\ExploreArea;
use App\Models\ExploreRegion;
use App\Models\Message;
use App\Models\Order;
use App\Models\User;
use App\Services\Order\ExploreApproval;
use Database\Seeders\ExploreSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    Notification::fake();
    $this->seed(ExploreSeeder::class);
    $this->user = User::factory()->create(['role' => UserRole::Customer]);
    Sanctum::actingAs($this->user);
    $this->region = ExploreRegion::where('slug', 'sumeru')->firstOrFail();
    $this->areas = $this->region->areas()->get();
});

function explorePayload(int $regionId, string $mode, array $items): array
{
    return [
        'region_id' => $regionId,
        'mode' => $mode,
        'items' => $items,
        'uid' => '812345678',
        'server' => 'asia',
        'game_username' => 'akun@example.com',
        'game_password' => 'rahasia123',
        'accept_disclaimer' => '1',
    ];
}

it('menampilkan wilayah beserta harga dan daerah', function () {
    $this->getJson('/api/v1/explore/regions')
        ->assertOk()
        ->assertJsonCount(8, 'data')
        ->assertJsonPath('data.0.name', 'Mondstadt')
        ->assertJsonPath('data.0.price_per_area', 35000)
        ->assertJsonPath('data.0.price_per_percent', 500)
        ->assertJsonPath('data.0.max_area_progress', 60)
        ->assertJsonPath('data.7.price_per_percent', 2500)
        ->assertJsonCount(5, 'data.0.areas');
});

it('menghitung joki per daerah tanpa progres dan menunggu admin', function () {
    $items = [
        ['area_id' => $this->areas[0]->id],
        ['area_id' => $this->areas[1]->id],
    ];

    $this->postJson('/api/v1/orders/explore', explorePayload($this->region->id, 'area', $items))
        ->assertCreated()
        ->assertJsonPath('data.status', 'awaiting_admin')
        ->assertJsonPath('data.total_amount', 90000)
        ->assertJsonPath('data.package.name', 'Explore Sumeru (Per Daerah)')
        ->assertJsonPath('data.expires_at', null)
        ->assertJsonCount(2, 'data.explore.items')
        ->assertJsonPath('data.explore.items.0.progress', null);

    $order = Order::firstOrFail();
    expect($order->requires_approval)->toBeTrue()
        ->and($order->package_id)->toBeNull()
        ->and(Message::where('order_id', $order->id)->count())->toBe(1);
});

it('joki per persen wajib mengisi progres sekarang', function () {
    $items = [['area_id' => $this->areas[0]->id]];

    $this->postJson('/api/v1/orders/explore', explorePayload($this->region->id, 'percent', $items))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('items.0.progress');

    expect(Order::count())->toBe(0);
});

it('menghitung joki per persen dari sisa sampai 100', function () {
    $items = [
        ['area_id' => $this->areas[0]->id, 'progress' => 70],
        ['area_id' => $this->areas[1]->id, 'progress' => 95],
    ];

    $this->postJson('/api/v1/orders/explore', explorePayload($this->region->id, 'percent', $items))
        ->assertCreated()
        ->assertJsonPath('data.total_amount', (30 + 5) * 1500);
});

it('menolak daerah dari wilayah lain dan daerah ganda', function () {
    $other = ExploreArea::where('region_id', '!=', $this->region->id)->firstOrFail();

    $this->postJson('/api/v1/orders/explore', explorePayload($this->region->id, 'percent', [
        ['area_id' => $other->id, 'progress' => 10],
    ]))->assertUnprocessable();

    $this->postJson('/api/v1/orders/explore', explorePayload($this->region->id, 'percent', [
        ['area_id' => $this->areas[0]->id, 'progress' => 10],
        ['area_id' => $this->areas[0]->id, 'progress' => 20],
    ]))->assertUnprocessable();
});

it('tidak bisa dibayar sebelum disetujui admin', function () {
    $no = $this->postJson('/api/v1/orders/explore', explorePayload($this->region->id, 'area', [
        ['area_id' => $this->areas[0]->id, 'progress' => 0],
    ]))->json('data.order_no');

    config(['services.midtrans.server_key' => 'SB-Mid-server-x', 'services.midtrans.client_key' => 'SB-Mid-client-x']);

    $this->postJson("/api/v1/orders/$no/payments/gateway")
        ->assertUnprocessable()
        ->assertJsonValidationErrors('order');
});

it('admin menyetujui lalu pengguna mendapat kartu bayar di chat', function () {
    $no = $this->postJson('/api/v1/orders/explore', explorePayload($this->region->id, 'area', [
        ['area_id' => $this->areas[0]->id, 'progress' => 10],
    ]))->json('data.order_no');

    $admin = User::factory()->create(['role' => UserRole::Admin]);
    app(ExploreApproval::class)->approve(Order::where('order_no', $no)->firstOrFail(), 40000, $admin->id, 'Diskon');

    $this->getJson("/api/v1/orders/$no")
        ->assertOk()
        ->assertJsonPath('data.status', 'pending_payment')
        ->assertJsonPath('data.total_amount', 40000);

    $messages = $this->getJson('/api/v1/chat/messages')->assertOk()->json('data');
    $last = end($messages);
    expect($last['type'])->toBe('payment_request')
        ->and($last['sender'])->toBe('admin')
        ->and($last['order']['status'])->toBe('pending_payment')
        ->and($last['order']['total_amount'])->toBe(40000);

    $this->getJson('/api/v1/chat/unread-count')->assertJsonPath('data.count', 1);
});

it('admin menolak dan order dibatalkan', function () {
    $no = $this->postJson('/api/v1/orders/explore', explorePayload($this->region->id, 'area', [
        ['area_id' => $this->areas[0]->id, 'progress' => 10],
    ]))->json('data.order_no');

    $admin = User::factory()->create(['role' => UserRole::Admin]);
    app(ExploreApproval::class)->reject(Order::where('order_no', $no)->firstOrFail(), 'Akun terkunci', $admin->id);

    $this->getJson("/api/v1/orders/$no")->assertJsonPath('data.status', 'cancelled');
});

it('pembatalan otomatis tidak menyentuh order yang menunggu admin', function () {
    $no = $this->postJson('/api/v1/orders/explore', explorePayload($this->region->id, 'area', [
        ['area_id' => $this->areas[0]->id, 'progress' => 10],
    ]))->json('data.order_no');

    Order::where('order_no', $no)->update(['created_at' => now()->subDays(3)]);
    $this->artisan('orders:cancel-expired')->assertSuccessful();

    expect(Order::where('order_no', $no)->value('status'))->toBe(OrderStatus::PendingPayment);
});

it('batas bayar dihitung sejak disetujui admin', function () {
    $no = $this->postJson('/api/v1/orders/explore', explorePayload($this->region->id, 'area', [
        ['area_id' => $this->areas[0]->id, 'progress' => 10],
    ]))->json('data.order_no');

    Order::where('order_no', $no)->update(['created_at' => now()->subDays(3)]);
    $order = Order::where('order_no', $no)->firstOrFail();
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    app(ExploreApproval::class)->approve($order, 35000, $admin->id);

    $this->artisan('orders:cancel-expired')->assertSuccessful();
    expect(Order::where('order_no', $no)->value('status'))->toBe(OrderStatus::PendingPayment);

    Order::where('order_no', $no)->update(['approved_at' => now()->subHours(25)]);
    $this->artisan('orders:cancel-expired')->assertSuccessful();
    expect(Order::where('order_no', $no)->value('status'))->toBe(OrderStatus::Cancelled);
});
