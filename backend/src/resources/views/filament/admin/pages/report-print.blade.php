<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Laporan Keuangan Mingguan - Paiminstore</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; color: #1d2738; font-family: Arial, Helvetica, sans-serif; font-size: 12px; }
        h1 { margin: 0 0 4px; font-size: 20px; }
        .muted { color: #8a94a6; margin: 0 0 20px; }
        .summary { display: flex; gap: 24px; margin-bottom: 20px; }
        .summary div { border: 1px solid #e7eaf0; border-radius: 8px; padding: 10px 14px; min-width: 180px; }
        .summary span { display: block; color: #8a94a6; font-size: 10px; text-transform: uppercase; letter-spacing: .04em; margin-bottom: 4px; }
        .summary strong { font-size: 16px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border-bottom: 1px solid #e7eaf0; padding: 8px 10px; text-align: left; }
        th { background: #f3f5f9; font-size: 10px; text-transform: uppercase; letter-spacing: .04em; color: #8a94a6; }
        td.num { text-align: right; white-space: nowrap; }
        .empty { padding: 24px; text-align: center; color: #8a94a6; border: 1px dashed #e7eaf0; border-radius: 8px; }
        @page { size: A4; margin: 14mm; }
        @media print {
            body { padding: 0; }
            .no-print { display: none !important; }
        }
    </style>
</head>
<body>
    <div class="no-print" style="margin-bottom:16px">
        <button onclick="window.print()" style="padding:8px 14px;border:0;border-radius:6px;background:#22314f;color:#fff;font-weight:700;cursor:pointer">Cetak / Simpan PDF</button>
    </div>

    <h1>Laporan Keuangan Mingguan Paiminstore</h1>
    <p class="muted">Periode {{ $start->translatedFormat('d M Y') }} &ndash; {{ $end->translatedFormat('d M Y') }}</p>

    <div class="summary">
        <div><span>Total Transaksi Lunas</span><strong>{{ $payments->count() }} Transaksi</strong></div>
        <div><span>Pendapatan Bersih</span><strong>Rp {{ number_format($revenue, 0, ',', '.') }}</strong></div>
        <div><span>Rata-rata per Transaksi</span><strong>Rp {{ number_format($payments->count() ? $revenue / $payments->count() : 0, 0, ',', '.') }}</strong></div>
    </div>

    @if ($payments->isEmpty())
        <div class="empty">Belum ada pembayaran lunas minggu ini.</div>
    @else
        <table>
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
                        <td>{{ $payment->order?->order_no ?? '-' }}</td>
                        <td>{{ $payment->order?->user?->name ?? '-' }}</td>
                        <td>{{ $payment->order?->package?->name ?? '-' }}</td>
                        <td class="num">Rp {{ number_format((float) $payment->amount, 0, ',', '.') }}</td>
                        <td>{{ $payment->paid_at?->translatedFormat('d M Y, H:i') ?? '-' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <script>window.addEventListener('load', () => window.print());</script>
</body>
</html>
