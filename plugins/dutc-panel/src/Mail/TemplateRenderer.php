<?php

namespace WindingDuke77\DutcPanel\Mail;

use Illuminate\Mail\Markdown;
use WindingDuke77\DutcPanel\Models\Setting;

/** Turns an admin's template into an email, with the values the panel's own email would have used. */
final class TemplateRenderer
{
    /** Placeholders admins can use, with what each holds. */
    public const PLACEHOLDERS = [
        'name' => 'The user\'s username',
        'email' => 'The user\'s email address',
        'panel' => 'The panel\'s name',
        'greeting' => 'The panel\'s own greeting line',
        'lines' => 'The panel\'s own text for this email',
        'url' => 'The link the email points to',
        'action' => 'The text of the email\'s button',
        'button' => 'The button itself (put it on a line of its own)',
    ];

    /**
     * @param  array<string, string>  $values
     * @return array{subject: string, html: string, text: string}
     */
    public static function render(string $subject, string $body, array $values): array
    {
        $fill = fn (string $text, bool $escape): string => (string) preg_replace_callback(
            '/\{\{\s*([a-z_]+)\s*\}\}/',
            fn (array $m): string => $m[1] !== 'button' && array_key_exists($m[1], $values)
                ? ($escape ? self::escape($values[$m[1]]) : $values[$m[1]])
                : $m[0],
            $text,
        );

        // Values are escaped: a username or server name must not be able to add links or markup to the email.
        [$before, $after] = array_pad(preg_split('/\{\{\s*button\s*\}\}/', $fill($body, true), 2), 2, null);
        $url = $values['url'] ?? '';

        $html = app(Markdown::class)->render('dutc-panel::mail.layout', [
            'header' => (string) Setting::get('mail_header', ''),
            'before' => $before,
            'button' => $after !== null && filter_var($url, FILTER_VALIDATE_URL) !== false,
            'url' => $url,
            'action' => $values['action'] ?? '',
            'after' => (string) $after,
            'footer' => (string) Setting::get('mail_footer', ''),
        ])->toHtml();

        $text = trim(implode("\n\n", array_filter([
            Setting::get('mail_header'),
            $fill((string) preg_replace('/\{\{\s*button\s*\}\}/', ($values['action'] ?? '') . ': ' . $url, $body), false),
            Setting::get('mail_footer'),
        ])));

        return ['subject' => $fill($subject, false), 'html' => $html, 'text' => $text];
    }

    /** A value as plain text in Markdown: no HTML, and no link, image or emphasis made from [ ] ( ) ! * _ ` or \. */
    public static function escape(string $value): string
    {
        return (string) preg_replace('/([\\\\`*_\[\]()!])/', '\\\\$1', e($value));
    }
}
