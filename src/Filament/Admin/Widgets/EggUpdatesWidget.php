<?php

namespace WindingDuke77\DutcAdmin\Filament\Admin\Widgets;

use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use WindingDuke77\DutcAdmin\Filament\Admin\EggUpdateActions;
use WindingDuke77\DutcAdmin\Models\EggUpdate;

/** Eggs in use whose source has changed, or could not be checked. On the dashboard and above the Eggs list. */
class EggUpdatesWidget extends TableWidget
{
    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 1;

    public static function canView(): bool
    {
        return config('dutc-admin.egg_updates') && user()?->can('update egg') && EggUpdate::query()->notice()->exists();
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Egg updates')
            ->description('Eggs in use that differ from their source. Checked once a day.')
            ->query(fn () => EggUpdate::query()->notice()->with('egg'))
            ->defaultSort('egg_id')
            ->columns([
                TextColumn::make('egg.name')->label('Egg'),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->state(fn (EggUpdate $update) => $update->status())
                    ->color(fn (string $state) => $state === 'Update available' ? 'warning' : 'gray')
                    ->tooltip(fn (string $state) => $state === 'Could not check' ? 'The source could not be fetched or read. This is not the same as no update.' : null),
                TextColumn::make('checked_at')->label('Checked')->since(),
            ])
            ->recordActions([EggUpdateActions::seeChanges()]);
    }
}
