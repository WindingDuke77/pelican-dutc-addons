<?php

namespace WindingDuke77\DutcStatus;

use WindingDuke77\DutcStatus\Models\Page;

/** A page's own colours as CSS. Only full #rrggbb values get through, so nothing typed can become other CSS. */
final class Theme
{
    private const DARK = '#f4f0fb';

    private const LIGHT = '#231b33';

    public static function colour(?string $hex): ?string
    {
        return is_string($hex) && preg_match('/^#[0-9a-f]{6}$/iD', $hex) ? strtolower($hex) : null;
    }

    /** auto, light or dark. A background of its own decides, so text is always readable on it. */
    public static function scheme(Page $page): string
    {
        if ($background = self::colour($page->background)) {
            return self::contrast($background, self::DARK) >= self::contrast($background, self::LIGHT) ? 'dark' : 'light';
        }

        return in_array($page->scheme, ['light', 'dark'], true) ? $page->scheme : 'auto';
    }

    public static function css(Page $page): string
    {
        $vars = [];
        if ($accent = self::colour($page->accent)) {
            $vars += ['--pink' => $accent, '--blue' => $accent, '--on-accent' => self::contrast($accent, '#1b1530') >= self::contrast($accent, '#ffffff') ? '#1b1530' : '#ffffff'];
        }
        if ($background = self::colour($page->background)) {
            $dark = self::scheme($page) === 'dark';
            $text = $dark ? self::DARK : self::LIGHT;
            $vars += [
                '--page' => $background,
                '--card' => self::mix($background, '#ffffff', $dark ? .07 : .7),
                '--card-2' => self::mix($background, '#ffffff', $dark ? .12 : .4),
                '--line' => self::mix($background, $text, .16),
                '--track' => self::mix($background, $text, .18),
                '--none' => self::mix($background, $text, .3),
                '--text' => $text,
                '--text-2' => self::mix($text, $background, .22),
            ];
        }
        if (!$vars) {
            return '';
        }

        // Outranks app.css, whose rules for light and dark name :root with an attribute.
        return ':root:root:root{' . implode('', array_map(fn (string $name, string $value) => "$name:$value;", array_keys($vars), $vars)) . "}\n";
    }

    public static function contrast(string $a, string $b): float
    {
        [$x, $y] = [self::luminance($a), self::luminance($b)];

        return (max($x, $y) + .05) / (min($x, $y) + .05);
    }

    private static function luminance(string $hex): float
    {
        [$r, $g, $b] = array_map(function (int $value): float {
            $value /= 255;

            return $value <= .03928 ? $value / 12.92 : (($value + .055) / 1.055) ** 2.4;
        }, self::rgb($hex));

        return .2126 * $r + .7152 * $g + .0722 * $b;
    }

    private static function mix(string $from, string $to, float $share): string
    {
        return vsprintf('#%02x%02x%02x', array_map(fn (int $a, int $b) => (int) round($a + ($b - $a) * $share), self::rgb($from), self::rgb($to)));
    }

    /** @return array{int, int, int} */
    private static function rgb(string $hex): array
    {
        return array_map('hexdec', str_split(substr($hex, 1), 2));
    }
}
