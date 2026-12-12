<?php

namespace App\Providers\Filament;

use App\Filament\Widgets\LatestOrdersWidget;
use App\Filament\Widgets\OperationalAlertsWidget;
use App\Filament\Widgets\QuickActionsWidget;
use App\Filament\Widgets\SalesOrdersChartWidget;
use App\Filament\Widgets\StoreOverviewWidget;
use App\Services\OwnerPreview;
use App\Services\StoreSettings;
use Filament\FontProviders\GoogleFontProvider;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Enums\Width;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * SHMRI admin panel.
 *
 * Design system: the brand palette below is anchored on the approved
 * identity values (docs/BRAND-GUIDELINES.md §3, mirrored by the storefront
 * tokens in resources/css/app.css) — primary #008B49, dark #006638,
 * deep #004D2B, charcoal #222321, muted #66736D, border #E2E8E5.
 * Filament generates its component colours (buttons, badges, focus rings,
 * active states) from these scales, so contrast pairs stay the documented
 * ones: white on primary-600 (#006638) is 7.10:1, white on primary-500
 * (#008B49) is 4.38:1 and is therefore never used for normal text.
 *
 * The panel font follows the merchant's «خط المتجر» setting
 * (StoreSettings::FONTS / store_font, default Tajawal) through Filament's
 * official ->font() API with the Google provider, loading exactly the
 * weights the storefront loads for the selected family. The custom theme
 * (resources/css/filament/admin/theme.css) is registered through the
 * official ->viteTheme() API and only refines Filament's own component
 * classes; no vendor files are touched.
 */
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
            ->brandLogoHeight('2.75rem')
            ->favicon(asset('brand/al-shamri-symbol-v2.svg'))
            ->font(
                family: fn (): string => $this->storeFont()['family'],
                url: fn (): string => 'https://fonts.googleapis.com/css2?family='
                    .$this->storeFont()['google'].'&display=swap',
                provider: GoogleFontProvider::class,
            )
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->colors([
                // Brand green scale: 500 = logo green, 600 = action green,
                // 800 = deep green (sidebar), 50 = soft green surface.
                'primary' => [
                    50 => '#EAF4EE',
                    100 => '#D3E9DB',
                    200 => '#A8D3B8',
                    300 => '#74B98F',
                    400 => '#3E9C66',
                    500 => '#008B49',
                    600 => '#006638',
                    700 => '#00562F',
                    800 => '#004D2B',
                    900 => '#003D22',
                    950 => '#002A17',
                ],
                // Green-tinted neutrals: 50 = subtle surface, 200 = border,
                // 500 = secondary text (>= 4.5:1 on white), 900 = charcoal.
                'gray' => [
                    50 => '#F5F7F6',
                    100 => '#EDF2EF',
                    200 => '#E2E8E5',
                    300 => '#CDD8D2',
                    400 => '#8A9A90',
                    500 => '#66736D',
                    600 => '#5C6B62',
                    700 => '#47554C',
                    800 => '#333D37',
                    900 => '#222321',
                    950 => '#171A18',
                ],
                // Status colours are functional only (brand guide §3.2);
                // success shares the brand green, as on the storefront.
                'success' => [
                    50 => '#E7F4EC',
                    100 => '#D3E9DB',
                    200 => '#A8D3B8',
                    300 => '#74B98F',
                    400 => '#3E9C66',
                    500 => '#008B49',
                    600 => '#006638',
                    700 => '#00562F',
                    800 => '#004D2B',
                    900 => '#003D22',
                    950 => '#002A17',
                ],
                'warning' => [
                    50 => '#FFF8E6',
                    100 => '#FFF4DB',
                    200 => '#FDE6B0',
                    300 => '#FBD27A',
                    400 => '#F5B544',
                    500 => '#D97706',
                    600 => '#B45309',
                    700 => '#92400E',
                    800 => '#78350F',
                    900 => '#5C2A0C',
                    950 => '#3D1C07',
                ],
                'danger' => [
                    50 => '#FDECEA',
                    100 => '#FBD5D1',
                    200 => '#F6ACA4',
                    300 => '#EE7E72',
                    400 => '#E04A3A',
                    500 => '#D92D20',
                    600 => '#B42318',
                    700 => '#912018',
                    800 => '#7A271A',
                    900 => '#5F1D14',
                    950 => '#3D120C',
                ],
                'info' => [
                    50 => '#EFF6FF',
                    100 => '#DCEBFD',
                    200 => '#B9D4FB',
                    300 => '#84B3F7',
                    400 => '#4E8DF0',
                    500 => '#2E6FDB',
                    600 => '#175CD3',
                    700 => '#1449A8',
                    800 => '#123B85',
                    900 => '#102F66',
                    950 => '#0B2047',
                ],
            ])
            ->sidebarCollapsibleOnDesktop()
            ->collapsibleNavigationGroups()
            ->sidebarWidth('17rem')
            ->collapsedSidebarWidth('4.75rem')
            ->maxContentWidth(Width::Full)
            ->navigationGroups([
                NavigationGroup::make('نظرة عامة')
                    ->icon('heroicon-o-home')
                    ->collapsible(),
                NavigationGroup::make('المبيعات والعمليات')
                    ->icon('heroicon-o-shopping-cart')
                    ->collapsible(),
                NavigationGroup::make('المنتجات والمخزون')
                    ->icon('heroicon-o-cube')
                    ->collapsible(),
                NavigationGroup::make('المحتوى والتسويق')
                    ->icon('heroicon-o-megaphone')
                    ->collapsible(),
                NavigationGroup::make('الإدارة')
                    ->icon('heroicon-o-shield-check')
                    ->collapsible(),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->navigationItems([
                NavigationItem::make('عرض المتجر')
                    ->url(fn (): string => route('owner-preview.enter'), shouldOpenInNewTab: true)
                    ->icon('heroicon-o-eye')
                    ->group('نظرة عامة')
                    ->sort(2)
                    ->visible(fn (): bool => app(OwnerPreview::class)->isAuthorized(auth()->user())),
            ])
            ->widgets([
                StoreOverviewWidget::class,
                OperationalAlertsWidget::class,
                QuickActionsWidget::class,
                SalesOrdersChartWidget::class,
                LatestOrdersWidget::class,
            ])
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

    /**
     * The merchant-selected store font, with a safe fallback so the panel
     * (including the login page) still renders if settings storage is not
     * reachable yet, e.g. before migrations run on a fresh install.
     *
     * @return array{key: string, label: string, family: string, google: string}
     */
    private function storeFont(): array
    {
        try {
            return app(StoreSettings::class)->font();
        } catch (\Throwable) {
            return ['key' => StoreSettings::DEFAULT_FONT, ...StoreSettings::FONTS[StoreSettings::DEFAULT_FONT]];
        }
    }
}
