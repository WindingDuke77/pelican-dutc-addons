<?php

namespace WindingDuke77\DutcServers\Notifications;

use App\Filament\Server\Pages\Console;
use App\Models\Server;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification as PanelNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Sent by CrashWatch to a server's owner when the server stopped without anybody stopping it. */
class ServerStopped extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Server $server) {}

    /** @return string[] */
    public function via(): array
    {
        return ['database', 'mail'];
    }

    /** @return array<string, mixed> */
    public function toDatabase(User $notifiable): array
    {
        return PanelNotification::make()
            ->title("{$this->server->name} stopped on its own")
            ->body('It may have crashed. Check its console.')
            ->danger()
            ->actions([Action::make('open')->label('Open console')->url($this->url())])
            ->getDatabaseMessage();
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage())
            ->subject("{$this->server->name} stopped on its own")
            ->greeting("Hello {$notifiable->username},")
            ->line("Your server {$this->server->name} stopped, and nobody pressed Stop or Kill. It may have crashed.")
            ->action('Open console', $this->url())
            ->line('You can turn these emails off for this server on its Server Details page.');
    }

    private function url(): string
    {
        return Console::getUrl(panel: 'server', tenant: $this->server);
    }
}
