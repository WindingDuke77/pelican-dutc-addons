<?php

namespace WindingDuke77\DutcPanel\Mail;

use App\Models\User;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Mail\Events\MessageSent;
use Throwable;
use WindingDuke77\DutcPanel\Models\Email;
use WindingDuke77\DutcPanel\Models\EmailTemplate;

/** Applies email templates as the panel sends mail, and keeps the email log. Neither may ever stop an email. */
final class MailEvents
{
    // The mail transport sends a copy of the message, so the log row travels in a header rather than by object.
    private const HEADER = 'X-Panel-Mail-Log';

    public static function sending(MessageSending $event): void
    {
        $message = $event->message;
        $notification = $event->data['__laravel_notification'] ?? null;
        $to = $message->getTo()[0] ?? null;
        $user = $to ? User::query()->where('email', $to->getAddress())->first() : null;
        $templated = false;

        try {
            $template = is_string($notification) && config('dutc-panel.email_templates') ? EmailTemplate::for($notification, $user?->language) : null;

            if ($template) {
                // Laravel hands over the panel's own text and link, so a password link stays the one it just made.
                $mail = TemplateRenderer::render($template->subject, $template->body, [
                    'name' => (string) ($user?->username ?? ''),
                    'email' => (string) ($to?->getAddress() ?? ''),
                    'panel' => (string) config('app.name'),
                    'greeting' => (string) ($event->data['greeting'] ?? ''),
                    'lines' => implode("\n\n", array_map('strval', [...($event->data['introLines'] ?? []), ...($event->data['outroLines'] ?? [])])),
                    'url' => (string) ($event->data['actionUrl'] ?? ''),
                    'action' => (string) ($event->data['actionText'] ?? ''),
                ]);

                $message->subject($mail['subject'])->html($mail['html'])->text($mail['text']);
                $templated = true;
            }
        } catch (Throwable $exception) {
            report($exception);
        }

        if (!config('dutc-panel.email_log')) {
            return;
        }

        try {
            $row = Email::query()->create([
                'user_id' => $user?->id,
                'to' => mb_substr((string) $to?->getAddress(), 0, 191),
                'subject' => mb_substr((string) $message->getSubject(), 0, 191),
                'notification' => is_string($notification) ? $notification : null,
                'templated' => $templated,
            ]);
            $message->getHeaders()->addTextHeader(self::HEADER, (string) $row->id);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    public static function sent(MessageSent $event): void
    {
        try {
            $id = $event->sent->getOriginalMessage()->getHeaders()->get(self::HEADER)?->getBodyAsString();

            if ($id) {
                Email::query()->whereKey((int) $id)->update(['status' => 'sent', 'sent_at' => now()]);
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
