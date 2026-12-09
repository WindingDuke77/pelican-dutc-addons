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

    /** $restarted: the node started it again by itself after the crash. */
    public function __construct(public Server $server, public bool $restarted = false) {}

    /** @return string[] */
    public function via(): array
    {
        return ['database', 'mail'];
    }

    /** @return array<string, mixed> */
    public function toDatabase(User $notifiable): array
    {
        return PanelNotification::make()
            ->title($this->title())
            ->body($this->restarted ? 'The node started it again. Check its console for what happened.' : 'It may have crashed. Check its console.')
            ->danger()
            ->actions([Action::make('open')->label('Open console')->url($this->url())])
            ->getDatabaseMessage();
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage())
            ->subject($this->title())
            ->greeting("Hello {$notifiable->username},")
            ->line($this->restarted
                ? "Your server {$this->server->name} crashed or stopped by itself, and the node started it again. Nobody pressed Start, Stop or Restart."
                : "Your server {$this->server->name} stopped, and nobody pressed Stop or Kill. It may have crashed.")
            ->action('Open console', $this->url())
            ->line('You can turn these emails off for this server on its Server Details page.');
    }

    private function title(): string
    {
        return $this->restarted ? "{$this->server->name} crashed and was restarted" : "{$this->server->name} stopped on its own";
    }

    private function url(): string
    {
        return Console::getUrl(panel: 'server', tenant: $this->server);
    }
}
