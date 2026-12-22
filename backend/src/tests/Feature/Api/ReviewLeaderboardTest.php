<?php

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Filament\Admin\Pages\Leaderboard;
use App\Models\ActivityLog;
use App\Models\Conversation;
use App\Models\Order;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function spend(User $user, int $total, array $overrides = [], int $refund = 0): Order
{
    $order = Order::create(array_merge([
        'order_no' => 'PMS-'.Str::upper(Str::random(8)), 'user_id' => $user->id, 'service_name' => 'Explore Sumeru',
        'status' => OrderStatus::Completed, 'price_snapshot' => $total, 'total_amount' => $total,
        'est_hours_snapshot' => 1, 'completed_at' => now(),
    ], $overrides));
    $order->payments()->create([
        'method' => PaymentMethod::Gateway, 'gateway_ref' => $order->order_no, 'amount' => $total,
        'status' => PaymentStatus::Paid, 'refunded_amount' => $refund,
    ]);

    return $order;
}

beforeEach(function () {
    $this->travelTo(now()->startOfMonth()->addDays(14)->startOfWeek()->addDays(2)->setTime(12, 0));
    $this->user = User::factory()->create(['name' => 'Firaas', 'role' => UserRole::Customer, 'status' => UserStatus::Active]);
    Sanctum::actingAs($this->user);
});

it('review hanya sekali dan hanya untuk pesanan selesai milik sendiri', function () {
    $done = spend($this->user, 1000);
    $working = spend($this->user, 1000, ['status' => OrderStatus::InProgress]);
    $other = spend(User::factory()->create(['role' => UserRole::Customer]), 1000);

    $this->getJson("/api/v1/orders/{$done->order_no}")->assertJsonPath('data.review', null);
    $this->postJson("/api/v1/orders/{$done->order_no}/review", ['rating' => 5, 'comment' => 'Mantap'])->assertCreated();
    $this->postJson("/api/v1/orders/{$done->order_no}/review", ['rating' => 1])->assertUnprocessable();
    $this->postJson("/api/v1/orders/{$working->order_no}/review", ['rating' => 5])->assertUnprocessable();
    $this->postJson("/api/v1/orders/{$other->order_no}/review", ['rating' => 5])->assertNotFound();
    $this->postJson("/api/v1/orders/{$done->order_no}/review", ['rating' => 6])->assertJsonValidationErrors('rating');

    expect(Review::count())->toBe(1);
    $this->getJson("/api/v1/orders/{$done->order_no}")
        ->assertJsonPath('data.review.rating', 5)->assertJsonPath('data.review.comment', 'Mantap');
});

it('leaderboard mengurutkan pengeluaran bersih dan menyembunyikan nama anonim', function () {
    $anon = User::factory()->create(['name' => 'Rahasia', 'role' => UserRole::Customer, 'show_on_leaderboard' => false]);
    $banned = User::factory()->create(['role' => UserRole::Customer, 'status' => UserStatus::Banned]);
    spend($this->user, 100000, [], 60000);
    spend($anon, 30000);
    spend($anon, 20000);
    spend($anon, 999999, ['status' => OrderStatus::InProgress]);
    spend($banned, 900000);

    $this->getJson('/api/v1/leaderboard')->assertOk()
        ->assertJsonCount(2, 'data.items')
        ->assertJsonPath('data.items.0', ['rank' => 1, 'name' => 'Anonim', 'total_spent' => 50000, 'order_count' => 2, 'is_me' => false])
        ->assertJsonPath('data.items.1', ['rank' => 2, 'name' => 'Firaas', 'total_spent' => 40000, 'order_count' => 1, 'is_me' => true])
        ->assertJsonPath('data.me.rank', 2)
        ->assertDontSee('Rahasia');
});

it('filter leaderboard mingguan dan bulanan', function () {
    spend($this->user, 1000);
    spend($this->user, 2000, ['completed_at' => now()->startOfWeek()->subMinute()]);
    spend($this->user, 4000, ['completed_at' => now()->startOfMonth()->subMinute()]);

    $this->getJson('/api/v1/leaderboard?period=weekly')->assertJsonPath('data.me.total_spent', 1000);
    $this->getJson('/api/v1/leaderboard?period=monthly')->assertJsonPath('data.me.total_spent', 3000);
    $this->getJson('/api/v1/leaderboard?period=all')->assertJsonPath('data.me.total_spent', 7000);
    $this->getJson('/api/v1/leaderboard?period=harian')->assertUnprocessable();
});

it('pengguna memilih anonim di leaderboard', function () {
    $this->putJson('/api/v1/me/leaderboard', ['show' => false])->assertOk()->assertJsonPath('data.show_on_leaderboard', false);
    expect($this->user->fresh()->show_on_leaderboard)->toBeFalse();
});

it('admin melihat dan mereset leaderboard tanpa menghapus pesanan', function () {
    spend($this->user, 5000, ['completed_at' => now()->subHour()]);
    Role::findOrCreate('super_admin', 'web');
    $admin = User::factory()->create(['role' => UserRole::Admin, 'status' => UserStatus::Active]);
    $admin->assignRole('super_admin');
    $this->actingAs($admin, 'web');

    $this->get('/admin/leaderboard')->assertOk()->assertSee('Firaas')->assertSee('Wilayah Explore')->assertSee('Review Pelanggan');
    Livewire::test(Leaderboard::class)->call('setPeriod', 'weekly')->assertSee('Firaas')
        ->call('resetLeaderboard')->assertDontSee('Firaas');

    expect(Order::count())->toBe(1)->and(ActivityLog::where('action', 'leaderboard.reset')->count())->toBe(1);
});

it('foto profil dan foto chat memakai alamat yang bisa dibuka aplikasi', function () {
    Storage::fake('public');
    config(['app.url' => 'https://beckend.test', 'filesystems.disks.public.url' => 'https://beckend.test/storage']);
    Storage::fake('public', ['url' => 'https://beckend.test/storage']);
    $jpeg = fn () => UploadedFile::fake()->image('foto.jpg', 40, 40);

    $url = $this->post('http://10.0.2.2:8000/api/v1/me/avatar', ['avatar' => $jpeg()], ['Accept' => 'application/json'])
        ->assertOk()->json('data.avatar_url');
    expect($url)->toStartWith('http://10.0.2.2:8000/storage/avatars/');
    expect($this->user->fresh()->avatar_url)->toStartWith('avatars/');

    $chat = $this->post('http://10.0.2.2:8000/api/v1/chat/messages', ['attachment' => $jpeg()], ['Accept' => 'application/json'])
        ->assertCreated()->json('data.attachment_url');
    expect($chat)->toStartWith('http://10.0.2.2:8000/storage/chat/');

    $this->post('/api/v1/me/avatar', ['avatar' => UploadedFile::fake()->create('virus.php', 10)], ['Accept' => 'application/json'])
        ->assertUnprocessable();
});
