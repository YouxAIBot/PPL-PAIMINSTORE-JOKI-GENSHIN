@php
    $rows = $this->rows();
    $start = $this->startsAt();
@endphp

<div>
<div class="paimin-page-head">
    <div>
        <h2>Leaderboard Top Spender</h2>
        <p>Total pesanan selesai dikurangi refund. {{ $start ? 'Dihitung sejak '.$start->locale('id')->translatedFormat('d M Y, H:i').'.' : 'Dihitung dari semua pesanan.' }}</p>
    </div>
    <button type="button" class="paimin-date" style="cursor:pointer" wire:click="resetLeaderboard" wire:confirm="Mulai leaderboard dari nol? Data pesanan tidak dihapus.">Reset Leaderboard</button>
</div>

<div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:16px">
    @foreach (\App\Services\Leaderboard\LeaderboardService::PERIODS as $key => $label)
        <button type="button" class="paimin-date" wire:click="setPeriod('{{ $key }}')" @style(['cursor:pointer', 'background:var(--paimin-navy);color:#fff' => $period === $key])>{{ $label }}</button>
    @endforeach
</div>

<div class="paimin-card">
    <div class="paimin-card-head">
        <h3>Peringkat</h3>
        <span>{{ $rows->count() }} pelanggan</span>
    </div>

    @if ($rows->isEmpty())
        <div class="paimin-empty">Belum ada pesanan selesai pada periode ini.</div>
    @else
        <table class="paimin-table">
            <thead>
                <tr>
                    <th>Peringkat</th>
                    <th>Pelanggan</th>
                    <th>Total Pengeluaran</th>
                    <th>Jumlah Order</th>
                    <th>Tampil di Aplikasi</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr wire:key="lb-{{ $row->user_id }}">
                        <td data-label="Peringkat">#{{ $row->rank }}</td>
                        <td data-label="Pelanggan">{{ $row->name }}</td>
                        <td data-label="Total Pengeluaran">Rp {{ number_format($row->total_spent, 0, ',', '.') }}</td>
                        <td data-label="Jumlah Order">{{ $row->order_count }}</td>
                        <td data-label="Tampil di Aplikasi">{{ $row->show_on_leaderboard ? 'Nama asli' : 'Anonim' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>
</div>
