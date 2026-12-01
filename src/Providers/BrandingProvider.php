<?php

namespace WindingDuke77\DutcPanel\Providers;

use App\Enums\CustomRenderHooks;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Illuminate\Support\ServiceProvider;
use WindingDuke77\DutcPanel\Whitelabel;

class BrandingProvider extends ServiceProvider
{
    public function boot(): void
    {
        if (!config('dutc-panel.branding')) {
            return;
        }

        $custom =fn (): bool => filled(config('dutc-panel.footer_text')) || filled(config('dutc-panel.footer_url')) || !config('dutc-panel.powered_by');

        FilamentView::registerRenderHook(
            PanelsRenderHook::STYLES_AFTER,
            fn (): string => Whitelabel::colourCss(config('dutc-panel.primary'))
                // Pelican's own credit line is hidden only when this add-on draws its own footer line.
                . ($custom() ? '<style>footer > a[href^="https://pelican.dev"] { display: none; }</style>' : ''),
        );

        // Inside Pelican's footer, so it keeps Pelican's spacing and colours on every theme.
        FilamentView::registerRenderHook(
            CustomRenderHooks::FooterEnd->value,
            fn (): string => $custom() ? view('dutc-panel::footer', [
                'text' => Whitelabel::footerText(config('dutc-panel.footer_text'), (string) config('app.name'), (int) date('Y')),
                'url' => config('dutc-panel.footer_url'),
                'poweredBy' => (bool) config('dutc-panel.powered_by'),
            ])->render() : '',
        );
    }
}
