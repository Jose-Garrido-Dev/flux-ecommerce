<?php

namespace App\Providers\Filament;

use App\Domain\System\Services\BrandService;
use App\Domain\System\Services\SettingsRepository;
use App\Filament\AvatarProviders\InitialsAvatarProvider;
use App\Filament\Pages\Dashboard;
use App\Http\Middleware\RequireAdminMfa;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\HtmlString;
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
            ->profile(isSimple: false)
            // Verificación en dos pasos con app de autenticación (Google Authenticator, Microsoft Authenticator, 1Password...).
            // Siempre se registra; RequireAdminMfa decide por usuario según sus permisos (FLUX_ADMIN_MFA).
            ->multiFactorAuthentication(
                [AppAuthentication::make()->recoverable()->recoveryCodeCount(8)],
                isRequired: true,
            )
            ->multiFactorAuthenticationRequiredMiddlewareName(RequireAdminMfa::class)
            ->brandName(fn () => app(SettingsRepository::class)
                ->get('business', 'store_name', config('app.name')).' · Admin')
            // Marca del cliente (Fase 15, Configuración → Marca): logo, ícono y color del panel
            ->brandLogo(fn () => app(BrandService::class)->url('logo'))
            ->darkModeBrandLogo(fn () => app(BrandService::class)->url('logo_dark') ?? app(BrandService::class)->url('logo'))
            ->brandLogoHeight('2.25rem')
            ->favicon(fn () => app(BrandService::class)->url('icon'))
            ->colors(fn () => ['primary' => Color::hex(app(BrandService::class)->panelColor())])
            ->navigationGroups([
                'Inicio', 'Catálogo', 'Inventario', 'Ventas', 'Logística', 'Clientes',
                'Marketing', 'Contenido', 'Inteligencia', 'Configuración', 'Sistema',
            ])
            ->databaseNotifications(false)
            ->defaultAvatarProvider(InitialsAvatarProvider::class)
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => view('filament.flux-styles'))
            // Versión instalada (Fase 15, docs/VERSIONES.md): ayuda al soporte a saber qué hay en cada tienda
            ->renderHook(PanelsRenderHook::SIDEBAR_FOOTER, fn () => new HtmlString(
                '<p class="flux-version" style="padding:.75rem 1.5rem;font-size:.75rem;opacity:.6">Versión '.e(config('flux.version')).'</p>'))
            ->sidebarCollapsibleOnDesktop()
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
