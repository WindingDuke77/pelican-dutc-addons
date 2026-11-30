<?php

namespace WindingDuke77\DutcPanel\Filament\Admin\Pages;

use App\Facades\Activity;
use Filament\Actions\Action;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use WindingDuke77\DutcPanel\Models\Setting;

/** A page of this add-on's settings. Seen with "view settings", saved with "update settings", like Pelican's Settings. */
abstract class SettingsPage extends Page implements HasSchemas
{
    use InteractsWithForms;

    protected string $view = 'dutc-panel::settings-page';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /** @return array<string, mixed> setting key => default */
    abstract protected function defaults(): array;

    /** @return array<int, mixed> form components, named after the setting keys */
    abstract protected function fields(): array;

    public static function canAccess(): bool
    {
        return (bool) user()?->can('view settings');
    }

    public function mount(): void
    {
        $this->form->fill($this->current());
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->disabled(fn () => !user()?->can('update settings'))->components($this->fields());
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('save')
                ->label('Save')
                ->tooltip('Save')
                ->icon('tabler-device-floppy')
                ->keyBindings(['mod+s'])
                ->authorize(fn () => (bool) user()?->can('update settings'))
                ->action(fn () => $this->save()),
        ];
    }

    public function save(): void
    {
        abort_unless(user()?->can('update settings'), 403);

        $state = array_intersect_key($this->form->getState(), $this->defaults());
        $before = $this->current();
        $changed = array_keys(array_filter($state, fn ($value, $key) => $value != ($before[$key] ?? null), ARRAY_FILTER_USE_BOTH));

        Setting::put(array_map(fn ($value) => $value ?? '', $state));

        if ($changed) {
            // Keys only: custom code and texts can be long, and the log is append-only.
            Activity::event('audit:settings.update')->property(['changes' => array_fill_keys($changed, ['old' => '', 'new' => '(changed)']), 'count' => count($changed)])->log();
        }

        Notification::make()->title($changed ? 'Saved' : 'Nothing changed')->success()->send();
        $this->redirect(static::getUrl());
    }

    /** @return array<string, mixed> */
    private function current(): array
    {
        $values = [];
        foreach ($this->defaults() as $key => $default) {
            $saved = Setting::get($key);
            $values[$key] = $saved === null ? $default : (is_bool($default) ? filter_var($saved, FILTER_VALIDATE_BOOL) : $saved);
        }

        return $values;
    }
}
