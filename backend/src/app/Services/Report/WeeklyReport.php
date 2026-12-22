<?php

namespace App\Services\Report;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Laporan keuangan satu minggu, Senin sampai Minggu (FA-14 dan FA-15).
 * Pendapatan bersih adalah nominal pembayaran lunas dikurangi refund, dihitung pada minggu pembayarannya.
 */
class WeeklyReport
{
    public readonly Carbon $start;

    public readonly Carbon $end;

    public function __construct(?string $date = null)
    {
        $day = $date && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? rescue(fn () => Carbon::parse($date), now(), false) : now();
        $this->start = Carbon::instance($day)->startOfWeek();
        $this->end = $this->start->copy()->endOfWeek();
    }

    public function payments(): Collection
    {
        return Payment::query()
            ->with(['order.user', 'order.package.category'])
            ->where('status', PaymentStatus::Paid)
            ->whereBetween('paid_at', [$this->start, $this->end])
            ->latest('paid_at')
            ->get();
    }

    public function revenue(): float
    {
        return $this->revenueBetween($this->start, $this->end);
    }

    /**
     * @return array{success: int, failed: int, refunded: int}
     */
    public function counts(): array
    {
        return [
            'success' => Payment::where('status', PaymentStatus::Paid)->whereBetween('paid_at', [$this->start, $this->end])->count(),
            'failed' => Payment::where('status', PaymentStatus::Failed)->whereBetween('updated_at', [$this->start, $this->end])->count(),
            // Refund dari webhook tidak mengisi refunded_at, jadi pakai waktu perubahan terakhir.
            'refunded' => Payment::query()
                ->where(fn ($query) => $query->where('status', PaymentStatus::Refunded)->orWhere('refunded_amount', '>', 0))
                ->whereBetween(DB::raw('coalesce(refunded_at, updated_at)'), [$this->start, $this->end])
                ->count(),
        ];
    }

    /**
     * @return Collection<string, array{count: int, revenue: float}>
     */
    public function breakdown(): Collection
    {
        return $this->payments()
            ->groupBy(fn (Payment $payment): string => $payment->order?->package?->category?->name
                ?? ($payment->order?->explore_mode ? 'Joki Explore Map' : 'Lainnya'))
            ->map(fn (Collection $rows): array => [
                'count' => $rows->count(),
                'revenue' => (float) $rows->sum(fn (Payment $payment): float => (float) $payment->amount - (float) $payment->refunded_amount),
            ])
            ->sortByDesc('revenue');
    }

    /**
     * @return array<int, array{label: string, revenue: float}>
     */
    public function trend(int $weeks = 8): array
    {
        return collect(range($weeks - 1, 0))->map(function (int $back): array {
            $start = $this->start->copy()->subWeeks($back);

            return [
                'label' => $start->format('d/m'),
                'revenue' => $this->revenueBetween($start, $start->copy()->endOfWeek()),
            ];
        })->all();
    }

    private function revenueBetween(Carbon $start, Carbon $end): float
    {
        return (float) Payment::query()
            ->where('status', PaymentStatus::Paid)
            ->whereBetween('paid_at', [$start, $end])
            ->sum(DB::raw('amount - refunded_amount'));
    }
}
