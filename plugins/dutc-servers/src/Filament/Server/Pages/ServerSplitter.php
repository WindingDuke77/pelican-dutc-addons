<?php

namespace WindingDuke77\DutcServers\Filament\Server\Pages;

use App\Enums\TablerIcon;
use App\Exceptions\DisplayException;
use App\Facades\Activity;
use App\Filament\Server\Pages\Console;
use App\Models\Server;
use App\Services\Servers\ServerDeletionService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Validation\ValidationException;
use Throwable;
use WindingDuke77\DutcServers\Models\Split;
use WindingDuke77\DutcServers\Splitter;

/** The servers split from this one, with "Split server" to make another and Delete to give one back. */
class ServerSplitter extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'splitter';

    protected static string|BackedEnum|null $navigationIcon = TablerIcon::ArrowsSplit;

    protected static ?int $navigationSort = 16;

    protected string $view = 'dutc-servers::table-page';

    public static function getNavigationLabel(): string
    {
        return 'Server Splitter';
    }

    public function getTitle(): string
    {
        return 'Server Splitter';
    }

    public static function canAccess(): bool
    {
        $server = Filament::getTenant();

        return $server instanceof Server && config('dutc-servers.splitter.enabled')
            && (user()?->can('splitter.create', $server) || user()?->can('splitter.delete', $server));
    }

    public function getSubheading(): string
    {
        $server = $this->server();
        $limit = fn (int $value, string $unit) => $value > 0 ? number_format($value) . $unit : 'unlimited';

        return "Move part of this server's memory, disk and CPU into a new server on the same node. Deleting a split server gives its share back. "
            . "This server has {$limit((int) $server->memory, ' MiB')} memory, {$limit((int) $server->disk, ' MiB')} disk and {$limit((int) $server->cpu, '%')} CPU now."
            . (($blocker = Splitter::blocker($server)) ? " $blocker" : '');
    }

    protected function getHeaderActions(): array
    {
        $server = $this->server();
        $blocker = Splitter::blocker($server);
        $min = Splitter::minimums();
        $eggs = Splitter::eggs();
        $most = fn (string $key) => max(0, (int) $server->$key - $min[$key]);

        return [
            Action::make('split')
                ->label('Split server')
                ->tooltip($blocker ?? 'Split server')
                ->icon(TablerIcon::ArrowsSplit)
                ->disabled($blocker !== null)
                ->authorize(fn () => (bool) user()?->can('splitter.create', $server))
                ->modalHeading('Split this server')
                ->modalDescription('The new server gets its own port and belongs to the same owner. It starts with no backups, databases or extra ports; ask an admin for those.'
                    . ($server->cpu > 0 ? '' : ' This server has unlimited CPU, so the new server shares it and gets unlimited CPU too.')
                    . ' If it gets one of this server\'s extra ports, restart this server to free the port.')
                ->schema([
                    TextInput::make('name')->label('Name')->required()->maxLength(191),
                    Select::make('egg_id')->label('Game')->options($eggs)->required()->searchable()->native(false)
                        ->default(array_key_exists($server->egg_id, $eggs) ? $server->egg_id : null),
                    TextInput::make('memory')->label('Memory to move (MiB)')->integer()->required()->minValue($min['memory'])->maxValue($most('memory'))
                        ->helperText("From {$min['memory']} to {$most('memory')} MiB."),
                    TextInput::make('disk')->label('Disk to move (MiB)')->integer()->required()->minValue($min['disk'])->maxValue($most('disk'))
                        ->helperText("From {$min['disk']} to {$most('disk')} MiB."),
                    TextInput::make('cpu')->label('CPU to move (%)')->integer()->required()->minValue($min['cpu'])->maxValue($most('cpu'))
                        ->helperText("From {$min['cpu']} to {$most('cpu')}%. 100% is one CPU core.")
                        ->visible($server->cpu > 0),
                ])
                ->modalSubmitActionLabel('Split')
                ->action(function (array $data) use ($server) {
                    try {
                        $child = app(Splitter::class)->split($server, $data, user());
                    } catch (DisplayException|ValidationException $exception) {
                        Notification::make()->title('The server was not split')->body($exception->getMessage())->danger()->send();

                        return;
                    } catch (Throwable $exception) {
                        report($exception);
                        Notification::make()->title('The server was not split')->body('The node could not create the new server. Nothing was taken from this server.')->danger()->send();

                        return;
                    }

                    $split = Split::query()->where('child_id', $child->id)->firstOrFail();
                    Activity::event('server:splitter.create')->subject($child)
                        ->property(['name' => $child->name, 'memory' => $split->memory, 'disk' => $split->disk, 'cpu' => $split->cpu])->log();
                    Notification::make()->title("Created {$child->name}")->body('It is installing now and appears in your server list.')->success()->send();
                    $this->redirect(static::getUrl());
                }),
        ];
    }

    public function table(Table $table): Table
    {
        $server = $this->server();

        return $table
            ->query(Split::query()->where('parent_id', $server->id)->with('child'))
            ->defaultSort('created_at')
            ->columns([
                TextColumn::make('child.name')->label('Server')
                    ->url(fn (Split $split) => $split->child ? Console::getUrl(panel: 'server', tenant: $split->child) : null),
                TextColumn::make('memory')->label('Memory')->suffix(' MiB'),
                TextColumn::make('disk')->label('Disk')->suffix(' MiB'),
                TextColumn::make('cpu')->label('CPU')->formatStateUsing(fn ($state) => $state ? "$state%" : 'Shared'),
                TextColumn::make('created_at')->label('Split')->since(),
            ])
            ->recordActions([
                Action::make('delete')
                    ->label('Delete')
                    ->tooltip('Delete it and take its resources back')
                    ->icon(TablerIcon::Trash)
                    ->color('danger')
                    ->authorize(fn () => (bool) user()?->can('splitter.delete', $server))
                    ->requiresConfirmation()
                    ->modalHeading(fn (Split $split) => 'Delete ' . ($split->child->name ?? 'this server') . '?')
                    ->modalDescription('The server and all its files and backups are deleted for good. Its memory, disk and CPU go back to this server.')
                    ->modalSubmitActionLabel('Delete it')
                    ->action(function (Split $split) use ($server) {
                        $child = $split->parent_id === $server->id ? $split->child : null;
                        if (!$child) {
                            return;
                        }

                        try {
                            app(ServerDeletionService::class)->handle($child);
                        } catch (Throwable $exception) {
                            report($exception);
                            Notification::make()->title("{$child->name} was not deleted")->body('Its node could not be reached. Try again later.')->danger()->send();

                            return;
                        }

                        Activity::event('server:splitter.delete')->property(['name' => $child->name])->log();
                        Notification::make()->title("Deleted {$child->name}")->body('Its memory, disk and CPU are back on this server.')->success()->send();
                        $this->redirect(static::getUrl());
                    }),
            ])
            ->emptyStateHeading('No split servers yet')
            ->emptyStateDescription('Servers you split from this one are listed here.')
            ->emptyStateIcon(TablerIcon::ArrowsSplit);
    }

    private function server(): Server
    {
        /** @var Server $server */
        $server = Filament::getTenant();

        return $server;
    }
}
