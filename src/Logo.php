<?php

namespace WindingDuke77\DutcStatus;

use Illuminate\Support\Facades\Storage;
use WindingDuke77\DutcStatus\Models\Page;

/** A page's logo and browser tab icon: an uploaded one, or the panel's own. Files are only ever read from this machine. */
final class Logo
{
    private const TYPES = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp', 'gif' => 'image/gif', 'svg' => 'image/svg+xml', 'ico' => 'image/x-icon'];

    /** The address to show on the page, or null for the built-in heartbeat. */
    public static function url(Page $page, string $base, string $kind = 'logo'): ?string
    {
        if ($file = self::file($page, $kind)) {
            return "$base/$kind?v=" . filemtime($file['path']);
        }

        // A panel logo on another site is shown from there, as the panel itself does.
        return $page->logo === 'panel' && ($outside = self::outside($kind)) ? $outside : null;
    }

    /** @return ?array{path: string, type: string} */
    public static function file(Page $page, string $kind = 'logo'): ?array
    {
        $path = match ($page->logo) {
            'own' => self::uploaded($page),
            'panel' => self::panel($kind),
            default => null,
        };
        $type = $path ? self::TYPES[strtolower(pathinfo($path, PATHINFO_EXTENSION))] ?? null : null;

        return $type && is_file($path) ? ['path' => $path, 'type' => $type] : null;
    }

    private static function uploaded(Page $page): ?string
    {
        // The saved name must be in this page's own folder, whatever was sent to the form.
        $file = (string) $page->logo_file;

        return preg_match('~^' . preg_quote($page->logoFolder(), '~') . '/[A-Za-z0-9_-]+\.(png|jpe?g|webp|gif)$~D', $file) ? Storage::disk(Page::DISK)->path($file) : null;
    }

    private static function panel(string $kind): ?string
    {
        // DUTC Panel's Branding keeps its uploads on the public disk.
        $branding = app()->providerIsLoaded('WindingDuke77\DutcPanel\Providers\DutcPanelPluginProvider') && config('dutc-panel.branding')
            ? (string) config($kind === 'icon' ? 'dutc-panel.favicon_file' : 'dutc-panel.logo_file') : '';
        if ($branding !== '') {
            return self::inside(Storage::disk('public')->path($branding), Storage::disk('public')->path(''));
        }

        $url = (string) config($kind === 'icon' ? 'app.favicon' : 'app.logo');
        $host = parse_url($url, PHP_URL_HOST);
        $path = (string) parse_url($url, PHP_URL_PATH);
        if ($path === '' || ($host && strcasecmp($host, (string) parse_url((string) config('app.url'), PHP_URL_HOST)) !== 0)) {
            return null;
        }
        if (str_starts_with($path, '/storage/')) {
            return self::inside(Storage::disk('public')->path(substr($path, 9)), Storage::disk('public')->path(''));
        }

        return self::inside(public_path(ltrim($path, '/')), public_path());
    }

    /** The real path, or null when it leads out of the folder. */
    private static function inside(string $path, string $folder): ?string
    {
        [$path, $folder] = [realpath($path), realpath($folder)];

        return $path && $folder && str_starts_with($path, $folder . DIRECTORY_SEPARATOR) ? $path : null;
    }

    private static function outside(string $kind): ?string
    {
        $url = (string) config($kind === 'icon' ? 'app.favicon' : 'app.logo');

        return str_starts_with($url, 'https://') && filter_var($url, FILTER_VALIDATE_URL) && !preg_match('/[\s"\';,]/', $url) ? $url : null;
    }

    /** What img-src must allow besides 'self'. */
    public static function origin(?string $url): ?string
    {
        return $url && str_starts_with($url, 'https://') ? 'https://' . parse_url($url, PHP_URL_HOST) . (($port = parse_url($url, PHP_URL_PORT)) ? ":$port" : '') : null;
    }
}
