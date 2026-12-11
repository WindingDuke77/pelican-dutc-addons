<?php

namespace WindingDuke77\DutcMetrics\Notifications;

use App\Filament\Pages\Auth\EditProfile;
use App\Models\Server;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification as PanelNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use WindingDuke77\DutcMetrics\Filament\Server\Pages\UsageHistory;
use WindingDuke77\DutcMetrics\Report;

/** Last month's usage of one server, sent to its owner on the 1st of the month. */
class MonthlyReport extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param  array<string, mixed>  $report  from Report::summarise */
    public function __construct(public Server $server, public string $month, public array $report) {}

    /** @return string[] */
    public function via(): array
    {
        return ['mail', 'database'];
    }

    /** @return array<string, mixed> */
    public function toDatabase(User $notifiable): array
    {
        return PanelNotification::make()
            ->title('Your usage report for ' . Report::label($this->month) . ' is ready')
            ->body("The report for {$this->server->name} is in your email.")
            ->info()
            ->actions(config('dutc-metrics.usage_history') ? [Action::make('open')->label('Open usage history')->url($this->historyUrl())] : [])
            ->getDatabaseMessage();
    }

    public function toMail(User $notifiable): MailMessage
    {
        $mail = (new MailMessage())
            ->subject("{$this->server->name}: usage in " . Report::label($this->month))
            ->greeting("Hello {$notifiable->username},")
            ->line("Here is how {$this->server->name} did in " . Report::label($this->month) . '.');
        foreach (Report::lines($this->report) as $line) {
            $mail->line($line);
        }
        if (config('dutc-metrics.usage_history')) {
            $mail->action('Open usage history', $this->historyUrl());
        }

        return $mail->line('CPU is a share of one core, so it can go above 100 %. To stop these emails, turn off Monthly usage report on the Usage report tab of your profile: '
            . EditProfile::getUrl(['tab' => Report::PROFILE_TAB . '::data::tab'], panel: 'app'));
    }

    private function historyUrl(): string
    {
        return UsageHistory::getUrl(panel: 'server', tenant: $this->server);
    }
}
