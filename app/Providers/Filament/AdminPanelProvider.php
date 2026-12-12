<?php

namespace App\Providers\Filament;

use App\Filament\Widgets\StoreOverviewWidget;
use App\Services\OwnerPreview;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->brandName('الشمري للبلاستيك')
            ->brandLogo(asset('brand/al-shamri-logo-v2.svg'))
            ->brandLogoHeight('3rem')
            ->favicon(asset('brand/al-shamri-symbol-v2.svg'))
            ->colors(['primary' => '#006638'])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->pages([Dashboard::class])
            ->navigationItems([
                NavigationItem::make('معاينة المتجر للمالك')
                    ->url(fn (): string => route('owner-preview.enter'), shouldOpenInNewTab: true)
                    ->icon('heroicon-o-eye')
                    ->group('الكتالوج')
                    ->sort(99)
                    ->visible(fn (): bool => app(OwnerPreview::class)->isAuthorized(auth()->user())),
            ])
            ->widgets([StoreOverviewWidget::class])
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
            ->authMiddleware([Authenticate::class]);
    }
}
