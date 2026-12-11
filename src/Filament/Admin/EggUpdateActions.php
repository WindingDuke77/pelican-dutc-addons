<?php

namespace WindingDuke77\DutcAdmin\Filament\Admin;

use App\Enums\TablerIcon;
use App\Models\Egg;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Throwable;
use WindingDuke77\DutcAdmin\Models\EggUpdate;
use WindingDuke77\DutcAdmin\Services\EggUpdates;

/** See changes, with Update egg, on an egg that has an update, and Check for updates on the Eggs list. */
final class EggUpdateActions
{
    /** Works on an Egg on its own page, or on an EggUpdate in the notice. */
    public static function seeChanges(): Action
    {
        $egg = fn (Model $record): Egg => $record instanceof EggUpdate ? $record->egg : $record;
        $update = fn (Model $record): ?EggUpdate => $record instanceof EggUpdate ? $record : EggUpdate::query()->find($record->getKey());

        return Action::make('dutc_egg_changes')
            ->label('See changes')
            ->icon(TablerIcon::FileDiff)
            ->color('warning')
            ->authorize(fn (Model $record) => (bool) user()?->can('update', $egg($record)))
            ->visible(fn (Model $record) => $update($record)?->changes !== null)
            ->modalHeading(fn (Model $record) => 'Changes to ' . $egg($record)->name)
            ->modalDescription('What the source has that this egg does not. Update egg uses Pelican\'s own updater, so servers keep the values they have set.')
            ->modalContent(fn (Model $record) => EggUpdates::changesHtml($update($record)?->changes ?? []))
            ->modalSubmitActionLabel('Update egg')
            ->action(function (Model $record) use ($egg): void {
                $egg = $egg($record);

                try {
                    EggUpdates::update($egg);
                } catch (Throwable $exception) {
                    report($exception);
                    Notification::make()->title("Could not update {$egg->name}")->body($exception->getMessage())->danger()->send();

                    return;
                }

                Notification::make()->title("Updated {$egg->name}")->body('Servers keep the values they have set.')->success()->send();
            });
    }

    public static function checkNow(): Action
    {
        return Action::make('dutc_check_egg_updates')
            ->label('Check for updates')
            ->icon(TablerIcon::Refresh)
            ->color('gray')
            ->authorize(fn () => (bool) user()?->can('update egg'))
            ->action(function (): void {
                EggUpdates::queueAll();
                Notification::make()->title('Checking the eggs in use')->body('Eggs with an update show above the list when the check is done. Reload the page to see them.')->success()->send();
            });
    }
}
