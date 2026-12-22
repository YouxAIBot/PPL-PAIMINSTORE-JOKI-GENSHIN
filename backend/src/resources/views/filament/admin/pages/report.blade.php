@php
    $report = $this->report();
    $payments = $report->payments();
    $revenue = $report->revenue();
    $counts = $report->counts();
    $breakdown = $report->breakdown();
    $trend = $report->trend();
    $highest = max(1, ...array_column($trend, 'revenue'));
    $date = $report->start->toDateString();
@endphp

<div>
<div class="paimin-page-head">
    <div>
        <h2>Laporan Keuangan Mingguan</h2>
        <p>Rekap pembayaran lunas dari Senin sampai Minggu.</p>
    </div>
    <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
        <button type="button" class="paimin-date" style="cursor:pointer" wire:click="shiftWeek(-1)">&larr; Sebelumnya</button>
        <span class="paimin-date">{{ $report->start->locale('id')->translatedFormat('d M') }} &ndash; {{ $report->end->locale('id')->translatedFormat('d M Y') }}</span>
        @unless ($report->end->isFuture())
            <button type="button" class="paimin-date" style="cursor:pointer" wire:click="shiftWeek(1)">Berikutnya &rarr;</button>
        @endunless
        <a class="paimin-date" href="{{ route('filament.admin.pages.laporan-keuangan.export', ['minggu' => $date]) }}">Unduh Excel</a>
        <a class="paimin-date" target="_blank" rel="noopener" href="{{ route('filament.admin.pages.laporan-keuangan.pdf', ['minggu' => $date]) }}">Cetak PDF</a>
    </div>
</div>

<div class="paimin-kpis">
    @foreach ([
        ['Pendapatan Bersih', 'Rp '.number_format($revenue, 0, ',', '.'), 'blue'],
        ['Transaksi Sukses', $counts['success'], 'green'],
        ['Transaksi Gagal', $counts['failed'], 'red'],
        ['Transaksi Refund', $counts['refunded'], 'amber'],
    ] as [$label, $value, $tone])
        <div class="paimin-kpi">
            <div class="paimin-kpi-top">
                <span class="paimin-kpi-label">{{ $label }}</span>
                <span class="paimin-kpi-dot {{ $tone }}"></span>
            </div>
            <div class="paimin-kpi-value">{{ $value }}</div>
        </div>
    @endforeach
</div>

<div class="paimin-card" style="margin-bottom:16px">
    <div class="paimin-card-head">
        <h3>Tren Pendapatan Bersih</h3>
        <span>8 minggu terakhir</span>
    </div>
    <div style="display:flex;gap:10px;align-items:flex-end;height:190px;padding:16px" role="img" aria-label="Grafik pendapatan bersih 8 minggu">
        @foreach ($trend as $point)
            <div style="flex:1;min-width:0;height:100%;display:flex;flex-direction:column;justify-content:flex-end;align-items:center;gap:6px;font-size:11px;color:var(--paimin-muted)" title="Minggu {{ $point['label'] }}: Rp {{ number_format($point['revenue'], 0, ',', '.') }}">
                <span style="white-space:nowrap">{{ $point['revenue'] > 0 ? number_format($point['revenue'] / 1000, 0, ',', '.').' rb' : '0' }}</span>
                <div style="width:100%;max-width:56px;height:{{ max(2, round($point['revenue'] / $highest * 120)) }}px;background:var(--paimin-navy);border-radius:4px 4px 0 0"></div>
                <span>{{ $point['label'] }}</span>
            </div>
        @endforeach
    </div>
</div>

<div class="paimin-card" style="margin-bottom:16px">
    <div class="paimin-card-head">
        <h3>Pendapatan per Jenis Joki</h3>
        <span>{{ $breakdown->count() }} jenis</span>
    </div>
    @if ($breakdown->isEmpty())
        <div class="paimin-empty">Belum ada pembayaran lunas pada minggu ini.</div>
    @else
        <table class="paimin-table">
            <thead><tr><th>Jenis Joki</th><th>Transaksi</th><th>Pendapatan Bersih</th></tr></thead>
            <tbody>
                @foreach ($breakdown as $name => $item)
                    <tr>
                        <td data-label="Jenis Joki">{{ $name }}</td>
                        <td data-label="Transaksi">{{ $item['count'] }}</td>
                        <td data-label="Pendapatan Bersih">Rp {{ number_format($item['revenue'], 0, ',', '.') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>

<div class="paimin-card">
    <div class="paimin-card-head">
        <h3>Rincian Pembayaran Lunas</h3>
        <span>{{ $payments->count() }} baris</span>
    </div>

    @if ($payments->isEmpty())
        <div class="paimin-empty">Belum ada pembayaran lunas pada minggu ini.</div>
    @else
        <table class="paimin-table">
            <thead>
                <tr>
                    <th>No. Order</th>
                    <th>Pengguna</th>
                    <th>Paket</th>
                    <th>Nominal</th>
                    <th>Dibayar</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($payments as $payment)
                    <tr>
                        <td data-label="No. Order"><span class="paimin-code">{{ $payment->order?->order_no ?? '-' }}</span></td>
                        <td data-label="Pengguna">{{ $payment->order?->user?->name ?? '-' }}</td>
                        <td data-label="Paket">{{ $payment->order?->display_name ?? '-' }}</td>
                        <td data-label="Nominal">Rp {{ number_format((float) $payment->amount, 0, ',', '.') }}</td>
                        <td data-label="Dibayar">{{ $payment->paid_at?->locale('id')->translatedFormat('d M Y, H:i') ?? '-' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>
</div>
