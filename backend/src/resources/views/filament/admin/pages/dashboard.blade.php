@php
    use App\Enums\PaymentMethod;
    use App\Enums\PaymentStatus;
    use App\Filament\Admin\Resources\OrderResource;
    use App\Filament\Admin\Resources\PaymentResource;

    $stats = $this->stats();
    $orders = $this->queue();
@endphp

<div>
<div class="paimin-page-head">
    <div>
        <h2>Order &amp; Prioritas Antrian</h2>
        <p>Pantau order aktif, verifikasi pembayaran manual, dan penugasan booster dari satu tempat.</p>
    </div>
    <span class="paimin-date">{{ now()->translatedFormat('d F Y') }}</span>
</div>

<div class="paimin-kpis">
    @foreach ($stats as $stat)
        <div class="paimin-kpi">
            <div class="paimin-kpi-top">
                <span class="paimin-kpi-label">{{ $stat['label'] }}</span>
                <span class="paimin-kpi-dot {{ $stat['tone'] }}"></span>
            </div>
            <div class="paimin-kpi-value">{{ $stat['value'] }}</div>
        </div>
    @endforeach
</div>

<div class="paimin-card">
    <div class="paimin-card-head">
        <h3>Daftar Antrian Aktif, Verifikasi Pembayaran &amp; Penugasan Booster</h3>
        <span>{{ $orders->count() }} antrian ditampilkan</span>
    </div>

    @if ($orders->isEmpty())
        <div class="paimin-empty">Belum ada antrian aktif. Order baru akan muncul di sini.</div>
    @else
        <table class="paimin-table">
            <thead>
                <tr>
                    <th>Antrian</th>
                    <th>No. Order</th>
                    <th>Layanan</th>
                    <th>Akun Game</th>
                    <th>Booster / Pembayaran</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($orders as $index => $order)
                    @php
                        $payment = $order->payments->sortByDesc('created_at')->first();
                        $pendingManual = $payment
                            && $payment->status === PaymentStatus::Pending
                            && $payment->method === PaymentMethod::Manual;
                        $server = $order->gameAccount?->server?->label();
                    @endphp
                    <tr>
                        <td><span class="paimin-code">{{ $this->rowNumber($index) }}</span></td>
                        <td><span class="paimin-code">{{ $order->order_no }}</span></td>
                        <td>
                            <span>{{ $order->package?->name ?? 'Paket dihapus' }}</span>
                            <span class="paimin-sub">{{ $order->package?->category?->name }}</span>
                        </td>
                        <td>
                            <span class="paimin-code">UID: {{ $order->gameAccount?->uid ?? '-' }}</span>
                            <span class="paimin-sub">{{ $server ? '('.$server.')' : '-' }}</span>
                        </td>
                        <td>
                            @if ($pendingManual)
                                <span>Transfer Manual</span>
                                <span class="paimin-sub">Bukti transfer menunggu dicek</span>
                            @elseif ($payment && $payment->method === PaymentMethod::Gateway && ! $order->booster)
                                <span>Midtrans QRIS</span>
                                <span class="paimin-sub">{{ $payment->status->label() }}</span>
                            @elseif ($order->booster)
                                <span>Booster: {{ $order->booster->name }}</span>
                                <span class="paimin-sub">Sedang dikerjakan</span>
                            @else
                                <span>Belum ditugaskan</span>
                                <span class="paimin-sub">Pilih booster</span>
                            @endif
                        </td>
                        <td>
                            @if ($pendingManual)
                                <a class="paimin-link" href="{{ PaymentResource::getUrl('index') }}">Verifikasi Bukti</a>
                            @elseif ($order->status === \App\Enums\OrderStatus::InProgress)
                                <span class="paimin-badge progress">Dikerjakan</span>
                            @elseif ($order->status === \App\Enums\OrderStatus::Completed)
                                <span class="paimin-badge done">Selesai</span>
                            @else
                                <a class="paimin-link" href="{{ OrderResource::getUrl('edit', ['record' => $order]) }}">Tugaskan Booster</a>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>
</div>
