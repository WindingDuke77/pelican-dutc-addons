<?php

namespace WindingDuke77\DutcPanel\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Sent when someone signs in from a browser the account has not used in the last 90 days. */
class NewSignIn extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $device, public ?string $ip, public string $time) {}

    /** @return string[] */
    public function via(): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage())
            ->subject('New sign-in to ' . config('app.name'))
            ->greeting('Hello ' . $notifiable->username . ',')
            ->line("Your account was just used to sign in from $this->device.")
            ->line('IP address: ' . ($this->ip ?? 'unknown'))
            ->line('Time: ' . $this->time)
            ->line('If this was you, there is nothing to do. If it was not, change your password now and turn on two-factor authentication.')
            ->action('Open ' . config('app.name'), config('app.url'));
    }
}
