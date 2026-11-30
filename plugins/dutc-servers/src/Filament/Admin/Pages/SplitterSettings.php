<?php

namespace WindingDuke77\DutcServers\Filament\Admin\Pages;

use App\Enums\TablerIcon;
use App\Facades\Activity;
use App\Helpers\ProcessEnv;
use App\Models\Egg;
use App\Traits\EnvironmentWriterTrait;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Artisan;

/** Server Splitter's settings, saved to .env like Pelican's own Settings. */
class SplitterSettings extends Page implements HasSchemas
{
    use EnvironmentWriterTrait;
    use InteractsWithForms;

    protected static ?string $slug = 'server-splitter';

    protected static string|BackedEnum|null $navigationIcon = TablerIcon::ArrowsSplit;

    protected string $view = 'dutc-servers::form-page';

    /** Form field => .env variable */
    private const VARIABLES = [
        'enabled' => 'DUTC_SPLITTER_ENABLED',
        'eggs' => 'DUTC_SPLITTER_EGGS',
        'min_memory' => 'DUTC_SPLITTER_MIN_MEMORY',
        'min_disk' => 'DUTC_SPLITTER_MIN_DISK',
        'min_cpu' => 'DUTC_SPLITTER_MIN_CPU',
        'max_children' => 'DUTC_SPLITTER_MAX_CHILDREN',
    ];

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function getNavigationLabel(): string
    {
        return 'Server Splitter';
    }

    public static function getNavigationGroup(): ?string
    {
        return trans('admin/dashboard.server');
    }

    public function getTitle(): string
    {
        return 'Server Splitter';
    }

    public function getSubheading(): ?string
    {
        return 'Owners (and subusers with the Server Splitter permission) can split a server into several. A new server takes its memory, disk and CPU out of the server it came from, runs on the same node and gives it all back when deleted. Servers with unlimited memory or disk cannot be split.'
            // Without this the Save button is simply missing (common on Docker, where .env may be read-only).
            . (is_writable(App::environmentFilePath()) ? '' : ' The panel cannot write its .env file, so nothing here can be saved: set the DUTC_SPLITTER_ values in the server environment instead.');
    }

    public static function canAccess(): bool
    {
        return (bool) user()?->can('view settings');
    }

    public function mount(): void
    {
        $this->form->fill(config('dutc-servers.splitter'));
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->disabled(fn () => !$this->canSave())
            ->components([
                Section::make()->columns()->schema([
                    Toggle::make('enabled')->label('Allow splitting')->columnSpanFull(),
                    Select::make('eggs')->label('Games a split server may use')->multiple()->searchable()->preload()->placeholder('All eggs')
                        ->options(fn () => Egg::query()->orderBy('name')->pluck('name', 'id'))->columnSpanFull(),
                    TextInput::make('min_memory')->label('Least memory per server (MiB)')->integer()->minValue(1)->required()
                        ->helperText('Both the new server and the one it came from keep at least this much.'),
                    TextInput::make('min_disk')->label('Least disk per server (MiB)')->integer()->minValue(1)->required(),
                    TextInput::make('min_cpu')->label('Least CPU per server (%)')->integer()->minValue(1)->required()
                        ->helperText('100% is one core. A server with unlimited CPU shares it with the servers split from it.'),
                    TextInput::make('max_children')->label('Most split servers per server')->integer()->minValue(1)->maxValue(100)->required(),
                ]),
            ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('save')
                ->label('Save')
                ->tooltip('Save')
                ->icon(TablerIcon::DeviceFloppy)
                ->keyBindings(['mod+s'])
                ->authorize(fn () => $this->canSave())
                ->action(fn () => $this->save()),
        ];
    }

    public function save(): void
    {
        abort_unless($this->canSave(), 403);

        $state = $this->form->getState();
        $values = [];
        foreach (self::VARIABLES as $field => $variable) {
            $values[$variable] = match ($field) {
                'enabled' => $state[$field] ? 'true' : 'false',
                'eggs' => implode(',', array_map('intval', $state[$field] ?? [])),
                default => (string) max(1, (int) $state[$field]),
            };
        }

        // Values set by the real process environment (Docker) cannot be changed in .env.
        $locked = array_keys(array_diff_key($values, ProcessEnv::except($values)));
        if ($values = ProcessEnv::except($values)) {
            $this->writeToEnvironment($values);
            // A cached config would otherwise keep the old values.
            Artisan::call('config:clear');
            Activity::event('audit:settings.update')->property(['changes' => array_map(fn ($value) => ['old' => '', 'new' => $value], $values), 'count' => count($values)])->log();
        }

        Notification::make()
            ->title('Saved')
            ->body($locked ? 'Set by the server environment, so not changed here: ' . implode(', ', $locked) : null)
            ->status($locked ? 'warning' : 'success')
            ->send();

        $this->redirect(static::getUrl());
    }

    private function canSave(): bool
    {
        return (bool) user()?->can('update settings') && is_writable(App::environmentFilePath());
    }
}
