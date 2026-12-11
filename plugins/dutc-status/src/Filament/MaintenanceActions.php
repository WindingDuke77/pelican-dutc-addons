<?php

namespace WindingDuke77\DutcStatus\Filament;

use App\Enums\SubuserPermission;
use App\Models\Server;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use WindingDuke77\DutcStatus\Maintenance;
use WindingDuke77\DutcStatus\Models\Item;

/**
 * Start and End maintenance, for the server's own Console, Admin's Edit Server, and a server row in Admin, Status
 * Pages. Allowed with Pelican's "settings.rename": owners and admins who may change the server always have it.
 */
final class MaintenanceActions
{
    /** @return list<Action> */
    public static function make(): array
    {
        $may = fn (?Model $record = null): bool => config('dutc-status.maintenance') && ($server = self::server($record)) !== null
            && (bool) user()?->can(SubuserPermission::SettingsRename, $server);

        return [
            Action::make('dutc_status_maintenance')->label('Maintenance')->icon('tabler-tool')->color('gray')
                ->authorize($may)
                ->visible(fn (?Model $record = null): bool => ($server = self::server($record)) !== null && !Maintenance::active($server))
                ->modalHeading('Put the server in maintenance')
                ->modalDescription('Status pages show it as Maintenance. That counts no down time and sends no alerts. Its users see a notice.')
                ->modalSubmitActionLabel('Start')
                ->schema([
                    Textarea::make('message')->label('Message')->maxLength(500)->rows(3)
                        ->helperText('Optional. Status pages and the server\'s users see it, so leave out private details.'),
                    DateTimePicker::make('ends_at')->label('Ends')->seconds(false)->timezone(fn (): string => user()?->timezone ?? config('app.timezone'))->after('now')
                        ->helperText('Optional. Empty: it lasts until someone ends it.'),
                ])
                ->action(function (array $data, ?Model $record = null): void {
                    $server = self::server($record);
                    abort_unless($server !== null, 404);
                    Maintenance::start($server, $data['message'] ?? null, filled($data['ends_at'] ?? null) ? Carbon::parse($data['ends_at']) : null, user());
                    Notification::make()->title('Maintenance started')->success()->send();
                }),
            Action::make('dutc_status_maintenance_end')->label('End maintenance')->icon('tabler-tool')->color('info')
                ->authorize($may)
                ->visible(fn (?Model $record = null): bool => ($server = self::server($record)) !== null && Maintenance::active($server))
                ->requiresConfirmation()
                ->modalHeading('End maintenance')
                ->modalDescription('Status pages check the server as usual again from the next minute.')
                ->modalSubmitActionLabel('End it')
                ->action(function (?Model $record = null): void {
                    $server = self::server($record);
                    abort_unless($server !== null, 404);
                    Maintenance::end($server);
                    Notification::make()->title('Maintenance ended')->success()->send();
                }),
        ];
    }

    /** The server a row or an Edit Server page is about, or the one whose pages these are. */
    private static function server(?Model $record): ?Server
    {
        $server = match (true) {
            $record instanceof Item => $record->kind === 'server' ? $record->server : null,
            $record instanceof Server => $record,
            default => Filament::getTenant(),
        };

        return $server instanceof Server ? $server : null;
    }
}
