<?php
namespace App\Providers\Filament;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\Widgets;
use Filament\Navigation\NavigationGroup;
use Filament\View\PanelsRenderHook;
use Illuminate\Support\Facades\Blade;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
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
            ->homeUrl(fn () => \App\Filament\Pages\Dashboard::getUrl())
            ->login(\App\Filament\Pages\Auth\Login::class)
            ->brandName('POS & Warehouse')
            ->colors([
                'primary' => Color::Amber,
                'danger' => Color::Rose,
                'gray' => Color::Zinc,
                'info' => Color::Sky,
                'success' => Color::Emerald,
                'warning' => Color::Orange,
            ])
            ->font('Inter')
            ->maxContentWidth(Width::Full)
            ->sidebarCollapsibleOnDesktop()
            ->sidebarWidth('14rem')
            ->collapsedSidebarWidth('4rem')
            ->darkMode(true)
            ->spa()
            ->spaUrlExceptions(fn (): array => [url('/admin/pos')])
            ->unsavedChangesAlerts()
            ->navigationGroups([
                NavigationGroup::make('POS')
                    ->icon('heroicon-o-shopping-cart')
                    ->collapsed(false),
                NavigationGroup::make('Warehouse')
                    ->icon('heroicon-o-building-storefront')
                    ->collapsed(false),
                NavigationGroup::make('Master Data')
                    ->icon('heroicon-o-circle-stack')
                    ->collapsed(true),
                NavigationGroup::make('Settings')
                    ->icon('heroicon-o-cog-6-tooth')
                    ->collapsed(true),
            ])
            ->globalSearchKeyBindings(['command+k', 'ctrl+k'])
            ->globalSearchFieldSuffix(fn (): ?string => match (PHP_OS_FAMILY) {
                'Darwin' => '⌘K',
                default => 'Ctrl+K',
            })
            // Load our CSS on top of Filament's compiled app.css (viteTheme would replace it).
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): string => Blade::render("@vite('resources/css/filament/admin/theme.css')"))
            ->renderHook(PanelsRenderHook::AUTH_LOGIN_FORM_AFTER, fn (): string => <<<'HTML'
                <div class="mt-3 pt-3 border-t border-gray-100 dark:border-gray-800 text-center">
                    <p class="text-[10px] text-gray-400">POS &amp; Warehouse v1.0</p>
                </div>
                HTML)
            // Width-based tweaks for the dashboard sales chart (called from its Chart.js onResize).
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): string => <<<'HTML'
                <script>
                window.__salesChartFit = function (chart, width) {
                    var narrow = width < 480, medium = width < 720;
                    var o = chart.options, s = o.scales;
                    s.y1.display = !narrow;                       // drop the right axis on phones
                    s.y.ticks.maxTicksLimit = narrow ? 4 : 6;
                    s.x.ticks.maxTicksLimit = narrow ? 5 : (medium ? 8 : 14);
                    s.x.ticks.font.size = narrow ? 9 : 10;
                    s.y.ticks.font.size = narrow ? 9 : 10;
                    o.plugins.legend.labels.padding = narrow ? 10 : 16;
                    o.plugins.legend.labels.font.size = narrow ? 10 : 11;
                    chart.data.datasets.forEach(function (d) {
                        if (d.type === 'bar') d.barPercentage = narrow ? 0.8 : 0.6;
                        if (d.type === 'line') d.borderWidth = narrow ? 2 : 2.5;
                    });
                };
                document.addEventListener('alpine:init', function () {
                    if (!window.filamentChartJsPlugins) window.filamentChartJsPlugins = [];
                    window.filamentChartJsPlugins.push({
                        id: 'salesChartFit',
                        beforeInit: function (chart) {
                            if (chart.options.onResize && chart.options.scales && chart.options.scales.y1) {
                                window.__salesChartFit(chart, chart.canvas.parentNode.clientWidth);
                            }
                        },
                    });
                });
                </script>
            HTML)
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\\Filament\\Widgets')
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
