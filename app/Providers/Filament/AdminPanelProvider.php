<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Auth\AdminLogin;
use App\Filament\Pages\Dashboard;
use App\Http\Middleware\AdminSecurityHeaders;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        $adminDomain = config('aiketawa.admin_domain');

        $panel
            ->default()
            ->id('admin')
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->brandName('AI Ketawa CMS')
            ->brandLogo(fn () => view('filament.components.brand-logo'))
            ->brandLogoHeight('2.75rem')
            ->font('Plus Jakarta Sans')
            ->darkMode(false)
            ->topbar(false)
            ->userMenu(false)
            ->sidebarWidth('15.5rem')
            ->collapsedSidebarWidth('4.75rem')
            ->sidebarCollapsibleOnDesktop()
            ->path(config('aiketawa.admin_path'))
            ->login(AdminLogin::class)
            ->profile()
            ->registration(false)
            ->multiFactorAuthentication(
                providers: [
                    AppAuthentication::make()->recoverable(),
                ],
                isRequired: (bool) config('aiketawa.admin_mfa_required', true),
            )
            ->colors([
                'primary' => '#1e3a8a',
                'danger' => '#850024',
                'warning' => '#fed01b',
                'success' => '#15803d',
                'info' => '#4059aa',
            ])
            ->navigationGroups([
                NavigationGroup::make('OPERASIONAL')->collapsible(false),
                NavigationGroup::make('KONTEN')->collapsible(false),
                NavigationGroup::make('SISTEM')->collapsible(false),
            ])
            ->renderHook(
                PanelsRenderHook::SIDEBAR_FOOTER,
                fn () => view('filament.components.sidebar-logout'),
            )
            ->renderHook(
                PanelsRenderHook::AUTH_LOGIN_FORM_AFTER,
                fn () => view('filament.components.login-footer'),
            )
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->middleware([
                AdminSecurityHeaders::class,
                DisableBladeIconComponents::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                AuthenticateSession::class,
                SubstituteBindings::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);

        if (filled($adminDomain)) {
            $panel->domain((string) $adminDomain);
        }

        return $panel;
    }
}
