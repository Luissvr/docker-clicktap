<?php

namespace App\Providers\Filament;

use App\Filament\Pages\ConfiguracionPrecios;
use App\Filament\Pages\Contabilidad;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\PublicacionesSitio;
use App\Filament\Pages\StockTarjetas;
use App\Filament\Pages\Ventas;
use App\Filament\Resources\ClienteResource\Pages\ListClientes;
use App\Filament\Resources\PaginaResource\Pages\ListPaginas;
use Filament\Enums\ThemeMode;
use Filament\FontProviders\LocalFontProvider;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Assets\Theme;
use Filament\Support\Colors\Color;
use Filament\Tables\View\TablesRenderHook;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    /**
     * Azul de clicktap.app como tono 600 (el que Filament usa en botones y enlaces).
     *
     * @var array<int, string>
     */
    public const BRAND_BLUE = [
        50 => '238, 243, 254',
        100 => '220, 231, 253',
        200 => '191, 210, 250',
        300 => '147, 179, 246',
        400 => '95, 141, 242',
        500 => '53, 112, 240',
        600 => '21, 89, 238',
        700 => '15, 74, 209',
        800 => '11, 61, 176',
        900 => '12, 51, 138',
        950 => '10, 33, 84',
    ];

    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->brandName('ClickTap')
            ->brandLogo(fn () => view('filament.components.brand-logo'))
            ->brandLogoHeight('auto')
            ->login()
            ->spa()
            ->databaseTransactions()
            ->bootUsing(fn () => app()->setLocale('es'))
            ->darkMode(false)
            ->defaultThemeMode(ThemeMode::Light)
            ->breadcrumbs(false)
            ->globalSearch(false)
            ->sidebarWidth('186px')
            ->collapsedSidebarWidth('72px')
            ->sidebarCollapsibleOnDesktop()
            ->collapsibleNavigationGroups(false)
            ->font('Inter', url: '/build/admin/fonts.css', provider: LocalFontProvider::class)
            ->theme(Theme::make('clicktap-admin')->html(fn (): string => self::themeUrl()))
            ->colors([
                'primary' => self::BRAND_BLUE,
                'gray' => Color::Slate,
            ])
            ->navigationGroups([
                NavigationGroup::make('Operación'),
                NavigationGroup::make('Administración'),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverClusters(in: app_path('Filament/Clusters'), for: 'App\\Filament\\Clusters')
            ->pages([
                Dashboard::class,
                Ventas::class,
                StockTarjetas::class,
                Contabilidad::class,
                PublicacionesSitio::class,
                ConfiguracionPrecios::class,
            ])
            ->renderHook(
                PanelsRenderHook::TOPBAR_START,
                fn () => view('filament.components.header-title')
            )
            ->renderHook(
                PanelsRenderHook::PAGE_START,
                fn () => view('filament.components.page-title')
            )
            ->renderHook(
                TablesRenderHook::TOOLBAR_START,
                fn () => view('filament.components.clientes-toolbar'),
                scopes: ListClientes::class
            )
            ->renderHook(
                TablesRenderHook::TOOLBAR_START,
                fn () => view('filament.components.paginas-toolbar'),
                scopes: ListPaginas::class
            )
            ->renderHook(
                PanelsRenderHook::TOPBAR_END,
                fn (): string => auth()->check()
                    ? Blade::render('@persist("ct-connection-status")@livewire("connection-status")@endpersist')
                    : ''
            )
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn () => view('filament.components.sidebar-motion')
            )
            ->renderHook(
                PanelsRenderHook::SIDEBAR_FOOTER,
                fn (): string => auth()->check()
                    ? Blade::render('@include("filament.components.sidebar-user-profile")')
                    : ''
            )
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

    /**
     * Dirección del tema calculada al dibujar la página, no al registrar el panel.
     *
     * El panel se registra antes de que TrustProxies lea X-Forwarded-Proto; si la dirección
     * se calculara entonces, detrás de Cloudflare Tunnel saldría con http:// y el navegador
     * bloquearía la hoja de estilos por contenido mixto.
     */
    private static function themeUrl(): string
    {
        $path = public_path('build/admin/theme.css');

        return asset('build/admin/theme.css').'?v='.(file_exists($path) ? filemtime($path) : time());
    }
}
