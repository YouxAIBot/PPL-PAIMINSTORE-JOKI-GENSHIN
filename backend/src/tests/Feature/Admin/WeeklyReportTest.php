<?php

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Filament\Admin\Pages\Report;
use App\Models\JokiPackage;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Services\Report\WeeklyReport;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function reportPayment(int $amount, array $payment = [], array $order = []): Payment
{
    $order = Order::create(array_merge([
        'order_no' => 'PMS-'.Str::upper(Str::random(8)),
        'user_id' => User::factory()->create()->id,
        'package_id' => JokiPackage::firstOrFail()->id,
        'status' => OrderStatus::Completed,
        'price_snapshot' => $amount, 'total_amount' => $amount, 'est_hours_snapshot' => 1,
    ], $order));

    return $order->payments()->create(array_merge([
        'method' => PaymentMethod::Gateway, 'gateway_ref' => $order->order_no, 'amount' => $amount,
        'status' => PaymentStatus::Paid, 'paid_at' => now(),
    ], $payment));
}

beforeEach(function () {
    $this->travelTo(now()->startOfWeek()->addDays(2)->setTime(12, 0));
    $this->seed(CatalogSeeder::class);
    Role::findOrCreate('super_admin', 'web');
    $admin = User::factory()->create(['role' => UserRole::Admin, 'status' => UserStatus::Active]);
    $admin->assignRole('super_admin');
    $this->actingAs($admin);

    reportPayment(100000, ['refunded_amount' => 25000, 'refunded_at' => now()]);
    reportPayment(40000, [], ['package_id' => null, 'service_name' => 'Explore Sumeru', 'explore_mode' => 'area']);
    reportPayment(5000, ['status' => PaymentStatus::Failed, 'paid_at' => null]);
    reportPayment(7000, ['status' => PaymentStatus::Refunded, 'refunded_amount' => 7000]);
    reportPayment(60000, ['paid_at' => now()->subWeek()]);
});

it('menghitung pendapatan, jumlah transaksi, rincian, dan tren mingguan', function () {
    $report = new WeeklyReport();

    expect($report->revenue())->toBe(115000.0)
        ->and($report->counts())->toBe(['success' => 2, 'failed' => 1, 'refunded' => 2])
        ->and($report->breakdown()->get('Joki Explore Map'))->toBe(['count' => 1, 'revenue' => 40000.0])
        ->and($report->breakdown()->sum('revenue'))->toBe(115000.0)
        ->and(array_column($report->trend(), 'revenue'))->toBe([0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 60000.0, 115000.0])
        ->and((new WeeklyReport(now()->subWeek()->toDateString()))->revenue())->toBe(60000.0)
        ->and((new WeeklyReport('ngawur'))->revenue())->toBe(115000.0);
});

it('admin melihat minggu lain dan mengekspor laporannya', function () {
    Livewire::test(Report::class)->assertSee('Rp 115.000')->assertSee('Joki Explore Map')
        ->call('shiftWeek', -1)->assertSee('Rp 60.000')->assertDontSee('Explore Sumeru');

    $this->get('/admin/laporan-keuangan')->assertOk()->assertSee('Tren Pendapatan Bersih');
    $this->get(route('filament.admin.pages.laporan-keuangan.pdf', ['minggu' => now()->subWeek()->toDateString()]))
        ->assertOk()->assertSee('Rp 60.000');
});

it('laporan tidak bisa dibuka tanpa login', function () {
    auth()->logout();
    $this->get(route('filament.admin.pages.laporan-keuangan.export'))->assertRedirect();
    $this->get(route('filament.admin.pages.laporan-keuangan.pdf'))->assertRedirect();
});
