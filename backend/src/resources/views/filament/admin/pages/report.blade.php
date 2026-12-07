@php
    $payments = $this->payments();
    $revenue = $this->revenue();
@endphp

<div>
<div class="paimin-page-head">
    <div>
        <h2>Laporan Keuangan Mingguan</h2>
        <p>Rekap pembayaran lunas dari Senin sampai Minggu ini.</p>
    </div>
    <span class="paimin-date">{{ now()->locale('id')->startOfWeek()->translatedFormat('d M') }} &ndash; {{ now()->locale('id')->endOfWeek()->translatedFormat('d M Y') }}</span>
</div>

<div class="paimin-kpis">
    <div class="paimin-kpi">
        <div class="paimin-kpi-top">
            <span class="paimin-kpi-label">Total Transaksi Lunas</span>
            <span class="paimin-kpi-dot green"></span>
        </div>
        <div class="paimin-kpi-value">{{ $payments->count() }} Transaksi</div>
    </div>
    <div class="paimin-kpi">
        <div class="paimin-kpi-top">
            <span class="paimin-kpi-label">Pendapatan Bersih</span>
            <span class="paimin-kpi-dot blue"></span>
        </div>
        <div class="paimin-kpi-value">Rp {{ number_format($revenue, 0, ',', '.') }}</div>
    </div>
    <div class="paimin-kpi">
        <div class="paimin-kpi-top">
            <span class="paimin-kpi-label">Rata-rata per Transaksi</span>
            <span class="paimin-kpi-dot amber"></span>
        </div>
        <div class="paimin-kpi-value">Rp {{ number_format($payments->count() ? $revenue / $payments->count() : 0, 0, ',', '.') }}</div>
    </div>
    <div class="paimin-kpi">
        <div class="paimin-kpi-top">
            <span class="paimin-kpi-label">Periode</span>
            <span class="paimin-kpi-dot red"></span>
        </div>
        <div class="paimin-kpi-value">Minggu Ini</div>
    </div>
</div>

<div class="paimin-card">
    <div class="paimin-card-head">
        <h3>Rincian Pembayaran Lunas</h3>
        <span>{{ $payments->count() }} baris</span>
    </div>

    @if ($payments->isEmpty())
        <div class="paimin-empty">Belum ada pembayaran lunas minggu ini.</div>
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
                        <td data-label="Paket">{{ $payment->order?->package?->name ?? '-' }}</td>
                        <td data-label="Nominal">Rp {{ number_format((float) $payment->amount, 0, ',', '.') }}</td>
                        <td data-label="Dibayar">{{ $payment->paid_at?->locale('id')->translatedFormat('d M Y, H:i') ?? '-' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>
</div>
