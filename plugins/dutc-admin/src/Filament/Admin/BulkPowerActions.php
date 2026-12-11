<?php

namespace WindingDuke77\DutcAdmin\Filament\Admin;

use App\Enums\TablerIcon;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Notifications\Notification;
use Illuminate\Support\Collection;
use WindingDuke77\DutcAdmin\Jobs\BulkPower;

/** Start, Stop, Restart and Kill for the ticked servers on Admin, Servers. */
final class BulkPowerActions
{
    public static function make(): BulkActionGroup
    {
        $icons = ['start' => TablerIcon::PlayerPlay, 'stop' => TablerIcon::PlayerStop, 'restart' => TablerIcon::Reload, 'kill' => TablerIcon::AlertSquare];
        $colours = ['start' => 'success', 'stop' => 'danger', 'restart' => 'gray', 'kill' => 'danger'];

        $actions = [];
        foreach (BulkPower::SIGNALS as $signal => $label) {
            $actions[] = BulkAction::make("dutc_power_$signal")
                ->label($label)
                ->icon($icons[$signal])
                // A menu item with its label: Pelican's button style would otherwise make it an icon button.
                ->grouped()
                ->color($colours[$signal])
                ->authorize(fn () => (bool) user()?->can('update server'))
                ->requiresConfirmation()
                ->modalHeading(fn (Collection $records) => "$label {$records->count()} " . ($records->count() === 1 ? 'server' : 'servers') . '?')
                ->modalDescription(fn (Collection $records) => BulkPower::nameList($records->pluck('name')->all()) . '. Suspended and installing servers are skipped.')
                ->modalSubmitActionLabel($label)
                ->deselectRecordsAfterCompletion()
                ->action(function (Collection $records) use ($signal, $label): void {
                    BulkPower::dispatch(user()->id, $signal, BulkPower::batches($records->modelKeys()));

                    Notification::make()
                        ->title("$label is being sent")
                        ->body('You get a notification when every server has had it.')
                        ->success()
                        ->send();
                });
        }

        return BulkActionGroup::make($actions)->label('Power')->icon(TablerIcon::Power);
    }
}
