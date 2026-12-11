<?php

namespace WindingDuke77\DutcServers\Filament\Server\Widgets;

use App\Enums\SubuserPermission;
use App\Enums\TablerIcon;
use App\Facades\Activity;
use App\Models\Server;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Facades\Filament;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Widgets\Widget;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Throwable;
use WindingDuke77\DutcServers\Games;

/** Saved console commands: a strip of buttons above the console, each sending its command like a typed one. */
class ConsoleButtons extends Widget implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    public const MOST = 12;

    protected string $view = 'dutc-servers::console-buttons';

    protected int|string|array $columnSpan = 'full';

    protected static bool $isLazy = false;

    #[Locked]
    public ?int $serverId = null;

    public function mount(): void
    {
        $this->serverId = Filament::getTenant()?->getKey();
    }

    /** Using and managing the buttons both need Pelican's console permission, as typing a command does. */
    public static function canView(): bool
    {
        $server = Filament::getTenant();

        return config('dutc-servers.console_buttons') && $server instanceof Server && (bool) user()?->can(SubuserPermission::ControlConsole, $server);
    }

    private function server(): Server
    {
        $server = Server::query()->findOrFail($this->serverId);
        abort_unless(config('dutc-servers.console_buttons') && user()?->can(SubuserPermission::ControlConsole, $server), 403);

        return $server;
    }

    /** Read once per request; a button's label, tooltip and confirmation all come from here. */
    private ?Collection $rows = null;

    private function buttons(): Collection
    {
        return $this->rows ??= DB::table('dutc_servers_console_buttons')->where('server_id', $this->serverId)->orderBy('sort')->orderBy('id')->get()->keyBy('id');
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        return ['buttons' => $this->buttons()];
    }

    public function runAction(): Action
    {
        $button = fn (array $arguments) => $this->buttons()->get((int) ($arguments['button'] ?? 0));

        return Action::make('run')
            ->label(fn (array $arguments) => $button($arguments)?->label ?? '')
            ->tooltip(fn (array $arguments) => $button($arguments)?->command)
            // Pelican's "Button Style: Icon" turns actions into icon buttons; these have no icon, only a label.
            ->button()
            ->color('gray')
            ->size('sm')
            // "Ask first" buttons open a confirmation; the others send at once.
            ->modal(fn (array $arguments) => (bool) $button($arguments)?->confirm)
            ->requiresConfirmation(fn (array $arguments) => (bool) $button($arguments)?->confirm)
            ->modalHeading(fn (array $arguments) => 'Send "' . $button($arguments)?->command . '"?')
            ->modalDescription('It is sent to the server console now.')
            ->modalSubmitActionLabel('Send')
            ->action(function (array $arguments) use ($button): void {
                $server = $this->server();
                $command = $button($arguments)?->command;
                if (!$command) {
                    return;
                }

                if ($server->isInConflictState() || !$server->retrieveStatus()->isStartingOrRunning()) {
                    Notification::make()->title('The server is not running')->body('Start it first, then press the button again.')->warning()->send();

                    return;
                }

                // As Pelican's own API sends a command, and with the same audit log entry as a typed one.
                try {
                    $server->send($command);
                } catch (Throwable $exception) {
                    report($exception);
                    Notification::make()->title('The command was not sent')->body('The node did not take it. Check the server is running, then try again.')->danger()->send();

                    return;
                }

                Activity::event('server:console.command')->subject($server)->property('command', $command)->log();
                Notification::make()->title("Sent: $command")->success()->send();
            });
    }

    public function manageAction(): Action
    {
        return Action::make('manage')
            ->label('Console buttons')
            ->icon(TablerIcon::Settings)
            ->color('gray')
            ->size('sm')
            ->modalHeading('Console buttons')
            ->modalDescription('Each button sends its command to the console. Tick "Ask first" for commands that need a second look.')
            ->modalSubmitActionLabel('Save')
            ->fillForm(function (): array {
                $buttons = $this->buttons()->map(fn ($row) => ['label' => $row->label, 'command' => $row->command, 'confirm' => (bool) $row->confirm])->all();
                if (!$buttons) {
                    // A server with no buttons yet starts with a few for its game.
                    $egg = $this->server()->egg;
                    $buttons = Games::starterButtons(Games::kind((string) $egg?->name, (array) $egg?->tags));
                }

                return ['buttons' => $buttons];
            })
            ->schema([
                Repeater::make('buttons')->hiddenLabel()
                    ->schema([
                        TextInput::make('label')->label('Label')->required()->maxLength(40),
                        TextInput::make('command')->label('Command')->required()->maxLength(255),
                        Checkbox::make('confirm')->label('Ask first'),
                    ])
                    ->columns(2)
                    ->maxItems(self::MOST)
                    ->reorderable(false)
                    ->defaultItems(0)
                    ->addActionLabel('Add a button'),
            ])
            ->action(function (array $data): void {
                $server = $this->server();
                $rows = collect(array_values($data['buttons'] ?? []))->take(self::MOST)->values()->map(fn (array $item, int $index) => [
                    'server_id' => $server->id,
                    'label' => mb_substr(trim((string) ($item['label'] ?? '')), 0, 40),
                    'command' => mb_substr(trim((string) ($item['command'] ?? '')), 0, 255),
                    'confirm' => (bool) ($item['confirm'] ?? false),
                    'sort' => $index,
                    'created_at' => now(),
                    'updated_at' => now(),
                ])->filter(fn (array $row) => $row['label'] !== '' && $row['command'] !== '')->all();

                DB::transaction(function () use ($server, $rows): void {
                    DB::table('dutc_servers_console_buttons')->where('server_id', $server->id)->delete();
                    DB::table('dutc_servers_console_buttons')->insert($rows);
                });
                $this->rows = null;

                Notification::make()->title('Console buttons saved')->success()->send();
            });
    }
}
