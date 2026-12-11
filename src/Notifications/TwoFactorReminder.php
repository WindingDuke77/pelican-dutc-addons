<?php

namespace WindingDuke77\DutcPanel\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;
use WindingDuke77\DutcPanel\Auth\TwoFactorRule;

/** Sent 7 days and 1 day before a user's 2FA grace period ends, while two-factor sign-in is still off. */
class TwoFactorReminder extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $days) {}

    /** @return string[] */
    public function via(): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $days = $this->days . ' ' . Str::plural('day', $this->days);

        return (new MailMessage())
            ->subject("Turn on two-factor sign-in within $days")
            ->greeting('Hello ' . $notifiable->username . ',')
            ->line(config('app.name') . " needs two-factor sign-in on your account. Please turn it on within $days.")
            ->line('After that, you can only open your profile until it is on.')
            ->action('Turn on two-factor sign-in', TwoFactorRule::profileUrl());
    }
}
