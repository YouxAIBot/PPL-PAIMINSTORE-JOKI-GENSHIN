@php
    use App\Filament\Admin\Pages\Dashboard;
    use App\Filament\Admin\Pages\Report;
    use App\Filament\Admin\Resources\ActivityLogResource;
    use App\Filament\Admin\Resources\ConversationResource;
    use App\Filament\Admin\Resources\JokiPackageResource;
    use App\Filament\Admin\Resources\PaymentResource;
    use App\Filament\Admin\Resources\UserResource;

    $current = url()->current();
    $is = fn (string $url): bool => $current === $url || str_starts_with($current, $url.'/');
    $nav = [
        ['label' => 'Order & Prioritas Antrian', 'url' => Dashboard::getUrl(), 'active' => $current === Dashboard::getUrl()],
        ['label' => 'Katalog & Paket Joki', 'url' => JokiPackageResource::getUrl(), 'active' => $is(JokiPackageResource::getUrl())],
        ['label' => 'Verifikasi Transfer & Refund', 'url' => PaymentResource::getUrl(), 'active' => $is(PaymentResource::getUrl())],
        ['label' => 'Inbox Chat Pelanggan', 'url' => ConversationResource::getUrl(), 'active' => $is(ConversationResource::getUrl())],
        ['label' => 'Laporan Keuangan Mingguan', 'url' => Report::getUrl(), 'active' => $is(Report::getUrl())],
        ['label' => 'Kelola Pengguna & Leaderboard', 'url' => UserResource::getUrl(), 'active' => $is(UserResource::getUrl())],
        ['label' => 'Log Audit Kredensial', 'url' => ActivityLogResource::getUrl(), 'active' => $is(ActivityLogResource::getUrl())],
    ];
@endphp

<x-filament-panels::layout.base :livewire="$livewire ?? null">
    <input type="checkbox" id="paimin-nav-toggle" class="paimin-nav-toggle" aria-hidden="true">

    <div class="paimin-shell">
        <header class="paimin-header">
            <label for="paimin-nav-toggle" class="paimin-menu" aria-label="Buka menu">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
            </label>

            <div class="paimin-brand">
                <span class="paimin-brand-mark" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 3a9 9 0 1 0 9 9"/><path d="M12 7v5l3 2"/><path d="M16 3h5v5"/></svg>
                </span>
                <div>
                    <h1>Panel Admin Paiminstore</h1>
                    <p>Kelola layanan, antrian order, verifikasi transfer manual, chat pelanggan &amp; laporan keuangan mingguan</p>
                </div>
            </div>

            <div class="paimin-header-actions">
                <span class="paimin-role">Owner / Admin</span>
                <a href="{{ route('filament.admin.pages.laporan-keuangan.export') }}" class="paimin-btn paimin-btn-light">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 3v12m0 0 4-4m-4 4-4-4"/><path d="M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/></svg>
                    Export Excel
                </a>
                <a href="{{ route('filament.admin.pages.laporan-keuangan.pdf') }}" target="_blank" rel="noopener" class="paimin-btn paimin-btn-dark">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M6 9V3h12v6"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><path d="M6 14h12v7H6z"/></svg>
                    Export PDF
                </a>
                <a href="{{ filament()->getProfileUrl() }}" class="paimin-avatar" title="Profil">
                    {{ strtoupper(substr(auth()->user()?->name ?? 'A', 0, 1)) }}
                </a>
                <form method="POST" action="{{ filament()->getLogoutUrl() }}" class="paimin-logout-form">
                    @csrf
                    <button type="submit" class="paimin-logout" title="Keluar">Keluar</button>
                </form>
            </div>
        </header>

        <div class="paimin-body">
            <label for="paimin-nav-toggle" class="paimin-nav-overlay" aria-hidden="true"></label>

            <aside class="paimin-sidebar">
                <div class="paimin-sidebar-label">Menu Utama</div>
                <nav>
                    @foreach ($nav as $item)
                        <a href="{{ $item['url'] }}" @class(['paimin-nav-item', 'is-active' => $item['active']])>
                            {{ $item['label'] }}
                        </a>
                    @endforeach
                </nav>
                <div class="paimin-sidebar-foot">
                    <span>Paiminstore Admin</span>
                    <small>v1.0 &middot; {{ now()->format('Y') }}</small>
                </div>
            </aside>

            <main class="paimin-main">
                {{ $slot }}
            </main>
        </div>
    </div>
</x-filament-panels::layout.base>
