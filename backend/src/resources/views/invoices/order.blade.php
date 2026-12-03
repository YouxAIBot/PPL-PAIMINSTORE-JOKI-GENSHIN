<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Invoice {{ $order->order_no }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; color: #172033; font-size: 12px; }
        h1 { margin-bottom: 4px; }
        table { width: 100%; border-collapse: collapse; margin-top: 24px; }
        td { padding: 10px 0; border-bottom: 1px solid #dce1e8; }
        td:first-child { color: #667085; width: 36%; }
        .total { font-size: 16px; font-weight: bold; }
    </style>
</head>
<body>
    <h1>Invoice</h1>
    <p>Paiminstore — {{ $order->order_no }}</p>
    <table>
        <tr><td>Nomor pesanan</td><td>{{ $order->order_no }}</td></tr>
        <tr><td>Tanggal bayar</td><td>{{ $order->paid_at?->toIso8601String() ?? $order->latestPayment?->updated_at?->toIso8601String() ?? '-' }}</td></tr>
        <tr><td>Nama pelanggan</td><td>{{ $order->user->name }}</td></tr>
        <tr><td>Email</td><td>{{ $order->user->email }}</td></tr>
        <tr><td>Paket</td><td>{{ $order->package->name }}</td></tr>
        <tr><td>Metode pembayaran</td><td>{{ $order->latestPayment?->method?->value ?? '-' }}</td></tr>
        <tr><td>Total</td><td class="total">Rp {{ number_format((int) $order->total_amount, 0, ',', '.') }}</td></tr>
    </table>
</body>
</html>
