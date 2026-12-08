<?php

namespace WindingDuke77\DutcPanel;

use Filament\Panel;
use Filament\Support\Colors\Color;
use Illuminate\Support\Facades\Storage;
use WindingDuke77\DutcPanel\Filament\Admin\Pages\Branding;

/** Branding: your name, logos, favicon, colour and footer. Applied to each panel by DutcPanelPlugin. */
final class Whitelabel
{
    public static function register(Panel $panel): void
    {
        // Pelican already applies APP_NAME, APP_LOGO and APP_FAVICON. Uploaded files are linked from their stored path
        // here, so a new domain (APP_URL) does not break them; the full addresses in .env are kept for e-mails.
        $url = fn (string $key): ?string => filled($file = config("dutc-panel.$key")) ? Storage::disk('public')->url($file) : null;

        if ($logo = $url('logo_file')) {
            $panel->brandLogo($logo);
        }

        if ($dark = $url('logo_dark_file') ?? (filled(config('dutc-panel.logo_dark')) ? config('dutc-panel.logo_dark') : null)) {
            $panel->darkModeBrandLogo($dark);
        }

        if ($favicon = $url('favicon_file')) {
            $panel->favicon($favicon);
        }

        if (filled($height = config('dutc-panel.logo_height'))) {
            $panel->brandLogoHeight($height);
        }

        if ($panel->getId() === 'admin') {
            $panel->pages([Branding::class]);
        }
    }

    /**
     * CSS variables for a brand colour, or '' for none or an invalid value. Output after the theme's own
     * variables, so it wins over any theme; --w-accent is the Slate theme's accent.
     */
    public static function colourCss(?string $hex): string
    {
        if (!is_string($hex) || !preg_match('/^#[0-9a-fA-F]{6}$/', $hex)) {
            return '';
        }

        $palette = Color::hex($hex);
        $vars = '';
        foreach ($palette as $shade => $value) {
            $vars .= "--primary-$shade:$value;";
        }

        // :root:root, not :root: it must outrank a theme that sets its variables on html.dark (as the Slate theme does),
        // whose stylesheet loads after this.
        // On a light page (DUTC Theme's light mode) the pale shades are hard to read, so darker ones are used there.
        return "<style>:root:root{{$vars}--w-accent:{$palette[300]};--w-accent-2:{$palette[400]};}"
            . "html:not(.dark):root{--w-accent:{$palette[600]};--w-accent-2:{$palette[700]};}</style>";
    }

    /** The footer line: {year} becomes the current year; empty means Pelican's own "© year name". */
    public static function footerText(?string $text, string $appName, int $year): string
    {
        return str_replace('{year}', (string) $year, filled($text) ? $text : "© {year} $appName");
    }
}
