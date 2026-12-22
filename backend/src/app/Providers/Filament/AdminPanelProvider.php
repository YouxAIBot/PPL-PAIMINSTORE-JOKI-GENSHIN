<?php

namespace App\Providers\Filament;

use App\Http\Middleware\SetAdminLocale;
use Filament\Enums\ThemeMode;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationBuilder;
use Filament\Navigation\NavigationItem;
use Filament\Navigation\MenuItem;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\MaxWidth;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Joaopaulolndev\FilamentEditProfile\Pages\EditProfilePage;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->middleware([SetAdminLocale::class], isPersistent: true)
            ->brandName('Paiminstore')
            ->spa()
            ->login()
            ->passwordReset()
            ->profile(\App\Filament\Pages\Auth\EditProfile::class, isSimple: false)
            ->defaultThemeMode(ThemeMode::Light)
            ->font('Montserrat')
            ->colors([
                'primary' => Color::hex('#284888'),
                'success' => Color::hex('#284888'),
            ])
            ->maxContentWidth(MaxWidth::SevenExtraLarge)
            ->navigation(fn (NavigationBuilder $builder): NavigationBuilder => $builder->items([
                NavigationItem::make('Order & Prioritas Antrian')
                    ->url(\App\Filament\Admin\Pages\Dashboard::getUrl())
                    ->icon('heroicon-o-clipboard-document-list')
                    ->isActiveWhen(fn (): bool => request()->routeIs('filament.admin.pages.dashboard'))
                    ->sort(1),
                NavigationItem::make('Katalog & Paket Joki')
                    ->url(\App\Filament\Admin\Resources\JokiPackageResource::getUrl())
                    ->icon('heroicon-o-squares-2x2')
                    ->isActiveWhen(fn (): bool => request()->routeIs('filament.admin.resources.joki-packages.*'))
                    ->sort(2),
                NavigationItem::make('Verifikasi Transfer & Refund')
                    ->url(\App\Filament\Admin\Resources\PaymentResource::getUrl())
                    ->icon('heroicon-o-banknotes')
                    ->isActiveWhen(fn (): bool => request()->routeIs('filament.admin.resources.payments.*'))
                    ->sort(3),
                NavigationItem::make('Inbox Chat Pelanggan')
                    ->url(\App\Filament\Admin\Resources\ConversationResource::getUrl())
                    ->icon('heroicon-o-chat-bubble-left-right')
                    ->isActiveWhen(fn (): bool => request()->routeIs('filament.admin.resources.conversations.*'))
                    ->sort(4),
                NavigationItem::make('Laporan Keuangan Mingguan')
                    ->url(\App\Filament\Admin\Pages\Report::getUrl())
                    ->icon('heroicon-o-chart-bar')
                    ->isActiveWhen(fn (): bool => request()->routeIs('filament.admin.pages.laporan-keuangan'))
                    ->sort(5),
                NavigationItem::make('Kelola Pengguna')
                    ->url(\App\Filament\Admin\Resources\UserResource::getUrl())
                    ->icon('heroicon-o-users')
                    ->isActiveWhen(fn (): bool => request()->routeIs('filament.admin.resources.users.*'))
                    ->sort(6),
                NavigationItem::make('Log Audit Kredensial')
                    ->url(\App\Filament\Admin\Resources\ActivityLogResource::getUrl())
                    ->icon('heroicon-o-shield-check')
                    ->isActiveWhen(fn (): bool => request()->routeIs('filament.admin.resources.activity-logs.*'))
                    ->sort(7),
            ]))
            ->discoverResources(in: app_path('Filament/Admin/Resources'), for: 'App\\Filament\\Admin\\Resources')
            ->pages([
                \App\Filament\Admin\Pages\Dashboard::class,
                \App\Filament\Admin\Pages\Report::class,
                \App\Filament\Admin\Pages\Leaderboard::class,
                \App\Filament\Admin\Pages\PaymentSettings::class,
            ])
            ->discoverClusters(in: app_path('Filament/Admin/Clusters'), for: 'App\\Filament\\Admin\\Clusters')
            ->discoverWidgets(in: app_path('Filament/Admin/Widgets'), for: 'App\\Filament\\Admin\\Widgets')
            ->widgets([
                \Awcodes\Overlook\Widgets\OverlookWidget::class,
            ])
            ->navigationGroups([
                NavigationGroup::make()
                    ->label('Katalog'),
                NavigationGroup::make()
                    ->label('Transaksi'),
                NavigationGroup::make()
                    ->label('Interaksi'),
                NavigationGroup::make()
                    ->label('Administrasi'),
                NavigationGroup::make()
                    ->label('Sistem'),
            ])
            ->userMenuItems([
                'profile' => MenuItem::make()
                    ->label(fn () => auth()->user()->name)
                    ->url(fn (): string => EditProfilePage::getUrl())
                    ->icon('heroicon-m-user-circle'),
                // 'profile' => \Filament\Navigation\MenuItem::make()
                //     ->label(fn () => auth()->user()->name)
                //     ->icon('heroicon-m-user-circle'),
            ])
            ->plugins([
                \BezhanSalleh\FilamentShield\FilamentShieldPlugin::make()
                    ->gridColumns([
                        'default' => 2,
                        'lg' => 3,
                    ])
                    ->sectionColumnSpan(1)
                    ->checkboxListColumns([
                        'default' => 2,
                        'lg' => 3,
                    ])
                    ->resourceCheckboxListColumns([
                        'default' => 2,
                        'lg' => 3,
                    ]),
                \Njxqlus\FilamentProgressbar\FilamentProgressbarPlugin::make()->color('#29b'),
                \DiogoGPinto\AuthUIEnhancer\AuthUIEnhancerPlugin::make()
                    ->showEmptyPanelOnMobile(false)
                    ->formPanelPosition('right')
                    ->formPanelWidth('40%')
                    ->emptyPanelBackgroundImageOpacity('70%')
                    ->emptyPanelBackgroundImageUrl('https://picsum.photos/seed/picsum/1260/750.webp/?blur=1'),
                \Awcodes\LightSwitch\LightSwitchPlugin::make()
                    ->position(\Awcodes\LightSwitch\Enums\Alignment::BottomCenter)
                    ->enabledOn([
                        'auth.login',
                        'auth.password',
                    ]),
                \Awcodes\Overlook\OverlookPlugin::make()
                    ->includes([
                        \App\Filament\Admin\Resources\UserResource::class,
                    ]),
                \Joaopaulolndev\FilamentEditProfile\FilamentEditProfilePlugin::make()
                    ->slug('my-profile')
                    ->setTitle('My Profile')
                    ->shouldRegisterNavigation(false)
                    ->shouldShowDeleteAccountForm(false)
                    ->shouldShowSanctumTokens(false)
                    ->shouldShowBrowserSessionsForm()
                    ->shouldShowAvatarForm(),
            ])
            ->resources([
                config('filament-logger.activity_resource'),
            ])
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                fn (): string => '<link rel="stylesheet" href="/css/paimin-admin.css?v=16">',
            )
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
