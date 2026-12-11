<?php

namespace WindingDuke77\DutcPanel\Providers;

use App\Models\ApiKey;
use App\Models\Role;
use Filament\Facades\Filament;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Validated;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use WindingDuke77\DutcPanel\Auth\LoginGuard;
use WindingDuke77\DutcPanel\Auth\TwoFactorRule;
use WindingDuke77\DutcPanel\Http\SsoController;
use WindingDuke77\DutcPanel\Mail\MailEvents;
use WindingDuke77\DutcPanel\Models\Email;
use WindingDuke77\DutcPanel\Models\Setting;
use WindingDuke77\DutcPanel\Models\SsoToken;

class DutcPanelPluginProvider extends ServiceProvider
{
    public function register(): void
    {
        Role::registerCustomDefaultPermissions('dutc_email_template');
        Role::registerCustomDefaultPermissions('dutc_email');
        // Application API keys can then be given access to single sign-on.
        ApiKey::registerCustomResourceName('dutc_sso');
    }

    public function boot(): void
    {
        Event::listen(MessageSending::class, [MailEvents::class, 'sending']);
        Event::listen(MessageSent::class, [MailEvents::class, 'sent']);

        // Sign-in protection. Each one checks its own switch when it runs.
        Event::listen(Failed::class, [LoginGuard::class, 'failed']);
        Event::listen(Validated::class, [LoginGuard::class, 'validated']);
        Event::listen(Login::class, [LoginGuard::class, 'login']);

        if (config('dutc-panel.sso')) {
            Route::middleware(['api', 'application-api', 'throttle:api.application'])
                ->prefix('/api/application/dutc')
                ->group(fn () => Route::post('/sso', [SsoController::class, 'issue']));
            Route::middleware(['web', 'throttle:20,1'])
                ->get('/dutc-sso/{token}', [SsoController::class, 'login'])
                ->where('token', '[A-Za-z0-9]{64}')
                ->name('dutc-panel.sso');
        }

        if (config('dutc-panel.theming')) {
            FilamentView::registerRenderHook(PanelsRenderHook::STYLES_AFTER, fn (): string => $this->customCode('css'));
            FilamentView::registerRenderHook(PanelsRenderHook::BODY_END, fn (): string => $this->customCode('js'));
        }

        if (TwoFactorRule::rule() !== 'off') {
            // In the layout, outside the page's Livewire component, so it stays while the page updates.
            FilamentView::registerRenderHook(PanelsRenderHook::CONTENT_START, fn (): string => TwoFactorRule::banner());
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->call(function (): void {
                Email::query()->where('created_at', '<', now()->subDays((int) config('dutc-panel.email_log_days', 30)))->delete();
                SsoToken::query()->where('expires_at', '<', now()->subDay())->delete();
            })->daily()->name('dutc-panel-housekeeping')->withoutOverlapping();

            // Also runs while the rule is off, to forget the start dates.
            $schedule->call(fn () => TwoFactorRule::daily())->daily()->name('dutc-panel-2fa-rules')->withoutOverlapping();
        });
    }

    /** The admin's own CSS or JavaScript, unless ?dutc-safe is in the address or this page is excluded. */
    private function customCode(string $kind): string
    {
        if (request()->has('dutc-safe')
            || (Filament::getCurrentPanel()?->getId() === 'admin' && !Setting::enabled('custom_in_admin'))
            || (request()->routeIs('filament.*.auth.*') && !Setting::enabled('custom_on_login', true))) {
            return '';
        }

        $code = trim((string) Setting::get($kind === 'css' ? 'custom_css' : 'custom_js', ''));
        if ($code === '') {
            return '';
        }

        // The code cannot close its own tag and turn into page markup.
        return $kind === 'css'
            ? '<style id="dutc-custom-css">' . str_ireplace('</style', '<\/style', $code) . '</style>'
            : '<script id="dutc-custom-js">' . str_ireplace('</script', '<\/script', $code) . '</script>';
    }
}
