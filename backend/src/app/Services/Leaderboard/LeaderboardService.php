<?php

namespace App\Services\Leaderboard;

use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\LeaderboardReset;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Peringkat pengeluaran pelanggan (AB-09): total order selesai dikurangi refund.
 */
class LeaderboardService
{
    public const PERIODS = ['all' => 'Semua Waktu', 'monthly' => 'Bulan Ini', 'weekly' => 'Minggu Ini'];

    public const LIMIT = 50;

    /**
     * @return Collection<int, object{rank: int, user_id: int, name: string, show_on_leaderboard: bool, total_spent: int, order_count: int}>
     */
    public function top(string $period, int $limit = self::LIMIT): Collection
    {
        return $this->ranked($period)->where('rank', '<=', $limit)->orderBy('rank')->get()->map($this->normalize(...));
    }

    public function forUser(string $period, int $userId): ?object
    {
        $row = $this->ranked($period)->where('user_id', $userId)->first();

        return $row ? $this->normalize($row) : null;
    }

    public function startsAt(string $period): ?Carbon
    {
        $start = match ($period) {
            'weekly' => now()->startOfWeek(),
            'monthly' => now()->startOfMonth(),
            default => null,
        };
        $reset = LeaderboardReset::query()->latest('reset_at')->first()?->reset_at;

        return $reset && (! $start || $reset->greaterThan($start)) ? $reset : $start;
    }

    private function ranked(string $period): Builder
    {
        $start = $this->startsAt($period);
        $refunds = DB::table('payments')->select('order_id')->selectRaw('sum(refunded_amount) as refunded')->groupBy('order_id');
        $net = 'sum(orders.total_amount - coalesce(refunds.refunded, 0))';

        $totals = DB::table('orders')
            ->join('users', 'users.id', '=', 'orders.user_id')
            ->leftJoinSub($refunds, 'refunds', 'refunds.order_id', '=', 'orders.id')
            ->where('orders.status', OrderStatus::Completed->value)
            ->where('users.role', UserRole::Customer->value)
            ->where('users.status', UserStatus::Active->value)
            ->when($start, fn (Builder $query) => $query->where('orders.completed_at', '>=', $start))
            ->groupBy('users.id', 'users.name', 'users.show_on_leaderboard')
            ->havingRaw("{$net} > 0")
            ->select('users.id as user_id', 'users.name', 'users.show_on_leaderboard')
            ->selectRaw("{$net} as total_spent")
            ->selectRaw('count(orders.id) as order_count')
            ->selectRaw("row_number() over (order by {$net} desc, count(orders.id) desc, users.id asc) as rank");

        return DB::query()->fromSub($totals, 'leaderboard');
    }

    private function normalize(object $row): object
    {
        $row->rank = (int) $row->rank;
        $row->user_id = (int) $row->user_id;
        $row->total_spent = (int) $row->total_spent;
        $row->order_count = (int) $row->order_count;
        $row->show_on_leaderboard = (bool) $row->show_on_leaderboard;

        return $row;
    }
}
