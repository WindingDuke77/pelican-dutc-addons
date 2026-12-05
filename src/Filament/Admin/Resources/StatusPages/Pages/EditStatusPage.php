<?php

namespace WindingDuke77\DutcStatus\Filament\Admin\Resources\StatusPages\Pages;

use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Resources\Pages\Enums\ContentTabPosition;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use WindingDuke77\DutcStatus\Access;
use WindingDuke77\DutcStatus\Checker;
use WindingDuke77\DutcStatus\Filament\Admin\Resources\StatusPages\StatusPageResource;
use WindingDuke77\DutcStatus\Models\Page;

/** @property Page $record */
class EditStatusPage extends EditRecord
{
    protected static string $resource = StatusPageResource::class;

    public function mount(int|string $record): void
    {
        parent::mount($record);
        // New servers and nodes are listed straight away, not only after the next check.
        if ($this->record->isMain()) {
            Checker::addMissing();
        }
    }

    public function getSubheading(): ?string
    {
        return match (true) {
            $this->record->isMain() && !config('dutc-status.main') => 'Turned off in Admin, Plugins, DUTC Status, Settings, so nobody can open it.',
            $this->record->disabled => 'Turned off by an admin, so nobody can open it.',
            !$this->record->served() => 'Its owner may not have status pages now, so nobody can open it.',
            Access::locked($this->record) && !$this->record->pin => 'No PIN has been set yet, so nobody can open the page. Set one on the Lock tab.',
            $this->record->isMain() => 'Checked every minute. Servers are hidden until you turn on Shown.',
            default => 'Checked every minute.',
        };
    }

    // The rows come first: they are what changes most.
    public function hasCombinedRelationManagerTabsWithContent(): bool
    {
        return true;
    }

    public function getContentTabLabel(): ?string
    {
        return 'Settings';
    }

    public function getContentTabPosition(): ?ContentTabPosition
    {
        return ContentTabPosition::After;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('open')->label('Open the page')->button()->hiddenLabel(false)->color('gray')->icon('tabler-external-link')
                ->url(fn (): string => $this->record->url(), true),
            Action::make('save')->label('Save')->button()->hiddenLabel(false)->icon('tabler-device-floppy')->keyBindings(['mod+s'])
                ->authorize(fn (): bool => (bool) user()?->can('update', $this->record))
                ->action(fn () => $this->save()),
            DeleteAction::make(),
        ];
    }

    protected function getFormActions(): array
    {
        return [];
    }

    /** The PIN is not a column: it is kept as a hash, and only when one was typed. */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $pin = Arr::pull($data, 'new_pin');
        $record->update($data);
        if (filled($pin)) {
            $record->setPin((string) $pin);
        }

        return $record;
    }

    protected function afterSave(): void
    {
        $this->data['new_pin'] = null;
    }
}
