@php
    use App\Filament\Admin\Pages\Dashboard;
    use App\Filament\Admin\Pages\Leaderboard;
    use App\Filament\Admin\Pages\PaymentSettings;
    use App\Filament\Admin\Pages\Report;
    use App\Filament\Admin\Resources\ActivityLogResource;
    use App\Filament\Admin\Resources\ConversationResource;
    use App\Filament\Admin\Resources\ExploreRegionResource;
    use App\Filament\Admin\Resources\JokiPackageResource;
    use App\Filament\Admin\Resources\OrderResource;
    use App\Filament\Admin\Resources\PaymentResource;
    use App\Filament\Admin\Resources\ReviewResource;
    use App\Filament\Admin\Resources\UserResource;

    $current = url()->current();
    $is = fn (string $url): bool => $current === $url || str_starts_with($current, $url.'/');
    $waiting = \App\Models\Order::where('status', \App\Enums\OrderStatus::PendingPayment)->where('requires_approval', true)->whereNull('approved_at')->count();
    $nav = [
        ['label' => 'Order & Prioritas Antrian', 'url' => Dashboard::getUrl(), 'active' => $current === Dashboard::getUrl()],
        ['label' => 'Semua Order'.($waiting ? " ({$waiting} menunggu)" : ''), 'url' => OrderResource::getUrl(), 'active' => $is(OrderResource::getUrl())],
        ['label' => 'Katalog & Paket Joki', 'url' => JokiPackageResource::getUrl(), 'active' => $is(JokiPackageResource::getUrl())],
        ['label' => 'Wilayah Explore', 'url' => ExploreRegionResource::getUrl(), 'active' => $is(ExploreRegionResource::getUrl())],
        ['label' => 'Verifikasi Transfer & Refund', 'url' => PaymentResource::getUrl(), 'active' => $is(PaymentResource::getUrl())],
        ['label' => 'QRIS & Rekening', 'url' => PaymentSettings::getUrl(), 'active' => $is(PaymentSettings::getUrl())],
        ['label' => 'Inbox Chat Pelanggan', 'url' => ConversationResource::getUrl(), 'active' => $is(ConversationResource::getUrl())],
        ['label' => 'Review Pelanggan', 'url' => ReviewResource::getUrl(), 'active' => $is(ReviewResource::getUrl())],
        ['label' => 'Laporan Keuangan Mingguan', 'url' => Report::getUrl(), 'active' => $is(Report::getUrl())],
        ['label' => 'Leaderboard', 'url' => Leaderboard::getUrl(), 'active' => $is(Leaderboard::getUrl())],
        ['label' => 'Kelola Pengguna', 'url' => UserResource::getUrl(), 'active' => $is(UserResource::getUrl())],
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
                    <h1><span class="paimin-brand-long">Panel Admin Paiminstore</span><span class="paimin-brand-short">Paiminstore</span></h1>
                    <p>Kelola layanan, antrian order, verifikasi transfer manual, chat pelanggan &amp; laporan keuangan mingguan</p>
                </div>
            </div>

            <div class="paimin-header-actions">
                <span class="paimin-role">Owner / Admin</span>
                <a href="{{ route('filament.admin.pages.laporan-keuangan.export') }}" class="paimin-btn paimin-btn-light" title="Export Excel">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 3v12m0 0 4-4m-4 4-4-4"/><path d="M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/></svg>
                    <span class="paimin-btn-label">Export Excel</span>
                </a>
                <a href="{{ route('filament.admin.pages.laporan-keuangan.pdf') }}" target="_blank" rel="noopener" class="paimin-btn paimin-btn-dark" title="Export PDF">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M6 9V3h12v6"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><path d="M6 14h12v7H6z"/></svg>
                    <span class="paimin-btn-label">Export PDF</span>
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

    <script>
        (() => {
            const labelTables = () => {
                document.querySelectorAll('.fi-ta-table').forEach((table) => {
                    const headers = [...table.querySelectorAll('thead th')].map((th) => th.innerText.replace(/\s+/g, ' ').trim());
                    if (!headers.length) return;
                    table.querySelectorAll('tbody tr').forEach((row) => {
                        if (row.querySelector('td[colspan]')) return;
                        [...row.querySelectorAll(':scope > td')].forEach((cell, index) => {
                            const header = headers[index];
                            if (cell.querySelector('input[type="checkbox"]')) {
                                cell.dataset.label = 'Pilih';
                                cell.classList.add('paimin-stack-check');
                            } else if (cell.classList.contains('fi-ta-actions-cell')) {
                                cell.dataset.label = 'Aksi';
                            } else if (header) {
                                cell.dataset.label = (header === 'Actions' || header === 'Aksi') ? 'Aksi' : header;
                            }
                        });
                    });
                    table.classList.add('paimin-stack-table');
                });
            };
            const fixFilterBadges = () => {
                document.querySelectorAll('.fi-ta-filters-dropdown .fi-icon-btn-badge-ctn').forEach((el) => {
                    const zero = (el.textContent || '').trim() === '0';
                    el.style.display = zero ? 'none' : '';
                });
            };
            let timer;
            const schedule = () => { clearTimeout(timer); timer = setTimeout(() => { labelTables(); fixFilterBadges(); }, 60); };
            const closeNav = () => {
                const toggle = document.getElementById('paimin-nav-toggle');
                if (toggle) toggle.checked = false;
            };
            document.addEventListener('DOMContentLoaded', () => { closeNav(); schedule(); });
            document.addEventListener('livewire:navigated', () => { closeNav(); schedule(); });
            window.addEventListener('pageshow', closeNav);
            const root = document.querySelector('.paimin-main') || document.body;
            new MutationObserver(schedule).observe(root, { childList: true, subtree: true });
        })();
    </script>
</x-filament-panels::layout.base>
