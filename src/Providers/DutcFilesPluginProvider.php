<?php

namespace WindingDuke77\DutcFiles\Providers;

use App\Enums\HeaderActionPosition;
use App\Enums\SubuserPermission;
use App\Enums\TablerIcon;
use App\Facades\Activity;
use App\Filament\Server\Resources\Files\Pages\EditFiles;
use App\Filament\Server\Resources\Files\Pages\ListFiles;
use App\Models\Backup;
use App\Models\Server;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use WindingDuke77\DutcFiles\Filament\Server\Pages\DutcListFiles;
use WindingDuke77\DutcFiles\Filament\Server\Widgets\QuickAccess;
use WindingDuke77\DutcFiles\Models\FileVersion;
use WindingDuke77\DutcFiles\Services\FileHistory;
use WindingDuke77\DutcFiles\Services\SaveCheck;
use WindingDuke77\DutcFiles\Services\Trash;
use Livewire\Livewire;
use Throwable;

class DutcFilesPluginProvider extends ServiceProvider
{
    public function boot(): void
    {
        Livewire::component('dutc-list-files', DutcListFiles::class);
        Livewire::component('dutc-quick-access', QuickAccess::class);
        Livewire::component('dutc-folder-tree', \WindingDuke77\DutcFiles\Filament\Server\Widgets\FolderTree::class);

        $this->swapFileManager();
        $this->checkBeforeSave();
        $this->fileHistory();
        $this->purgeTrashHourly();

        // Backups leave out the trash: it only holds what users deleted, and would make every backup bigger.
        Backup::creating(function (Backup $backup): void {
            $backup->ignored_files = array_values(array_unique([...(array) $backup->ignored_files, Trash::ROOT]));
        });

        // The trash lives in /.dutc-trash on each server; keep it out of the file list.
        FilamentView::registerRenderHook(
            PanelsRenderHook::STYLES_AFTER,
            fn (): string => '<style>.fi-ta-row:has(a[href$="/files/' . Trash::ROOT . '"]) { display: none; }'
                // "Hidden files" toggle: hide rows whose name starts with a dot (in the root or any folder).
                . 'html.dutc-hide-dotfiles .fi-ta-row:has(.fi-ta-cell-name a.fi-ta-col:is([href*="/files/."], [href*="%2F."], [href*="/edit/."])) { display: none; }</style>'
                // try: a browser that blocks storage throws on any localStorage use.
                . '<script>try { if (localStorage.getItem("dutc-hide-dotfiles")) document.documentElement.classList.add("dutc-hide-dotfiles"); } catch (e) {}</script>'
                // Quick Access and the folder tree for any theme; the Slate theme restyles them on top.
                . view('dutc-files::styles')->render(),
        );

        // Hidden folder picker for "Upload folder" on the file list.
        FilamentView::registerRenderHook(
            PanelsRenderHook::PAGE_START,
            fn (): string => ($server = Filament::getTenant()) instanceof Server
                ? view('dutc-files::folder-upload', ['serverUuid' => $server->uuid])->render()
                : '',
            scopes: [DutcListFiles::class],
        );

    }

    /**
     * Pelican's file page creates its own file client, so a plugin cannot reach its delete action or toolbar.
     * The file list address is pointed at a subclass instead; every other file page stays Pelican's.
     * Only when the route still points at Pelican's ListFiles, so a panel update that moves it leaves Pelican's page.
     */
    private function swapFileManager(): void
    {
        Event::listen(RouteMatched::class, function (RouteMatched $event): void {
            if ($event->route->getName() === 'filament.server.resources.files.index' && $event->route->getControllerClass() === ListFiles::class) {
                $event->route->uses(DutcListFiles::class);
            }
        });
    }

    /**
     * Check before save: Save and Save & Close in Pelican's file editor open a box instead of saving when a .json,
     * .yml or .yaml file does not parse. The box names the mistake and saves on Save anyway; other files save at once.
     * Set on the two buttons as Pelican makes them, so the editor stays Pelican's own page and keeps its own save code.
     */
    private function checkBeforeSave(): void
    {
        $problem = fn ($livewire): ?string => $livewire instanceof EditFiles && config('dutc-files.save_check')
            ? SaveCheck::problem($livewire->path, (string) ($livewire->data['editor'] ?? ''))
            : null;

        Action::configureUsing(function (Action $action) use ($problem): void {
            if (!in_array($action->getName(), ['fm_save', 'fm_save_and_close'], true)) {
                return;
            }

            $action
                // Hidden means no box: the click saves straight away, as Pelican does.
                ->modalHidden(fn ($livewire): bool => $problem($livewire) === null)
                ->modalIcon(TablerIcon::AlertTriangle)
                ->modalIconColor('warning')
                ->modalHeading('This file has a mistake')
                ->modalDescription(fn ($livewire): string => rtrim((string) $problem($livewire), '.') . '. A game or plugin may not read the file like this. Cancel to fix it, or save it anyway.')
                ->modalSubmitActionLabel('Save anyway');
        });
    }

    /**
     * File history: Save and Save & Close in Pelican's file editor first keep what the file holds now, and a History
     * button on the editor lists those versions with Restore. Added through Pelican's own hooks, a before step on the
     * two buttons and a custom header action, so the editor stays Pelican's page and keeps its own save code.
     */
    private function fileHistory(): void
    {
        if (!config('dutc-files.history')) {
            return;
        }

        Action::configureUsing(function (Action $action): void {
            if (!in_array($action->getName(), ['fm_save', 'fm_save_and_close'], true)) {
                return;
            }

            $action->before(function ($livewire): void {
                if (!$livewire instanceof EditFiles || !($server = Filament::getTenant()) instanceof Server) {
                    return;
                }
                try {
                    app(FileHistory::class)->keepCurrent($server, $livewire->path, user(), (string) ($livewire->data['editor'] ?? ''));
                } catch (Throwable $exception) {
                    report($exception); // a history that cannot be kept must not stop the save
                }
            });
        });

        EditFiles::registerCustomHeaderActions(HeaderActionPosition::Before, $this->historyAction());
    }

    private function historyAction(): Action
    {
        $server = fn (): Server => Filament::getTenant();
        $can = fn (SubuserPermission $permission): bool => (bool) user()?->can($permission, Filament::getTenant());
        $versions = fn (EditFiles $livewire) => app(FileHistory::class)->versions($server(), $livewire->path);
        $timezone = fn (): string => user()?->timezone ?: config('app.timezone');

        return Action::make('dutc_history')
            ->label('History')
            ->icon(TablerIcon::History)
            ->color('gray')
            ->authorize(fn () => $can(SubuserPermission::FileRead))
            ->modalHeading(fn (EditFiles $livewire) => 'History of ' . basename($livewire->path))
            ->modalDescription(fn (EditFiles $livewire) => $versions($livewire)->isEmpty()
                ? 'No older versions yet. Each time this file is saved here, the version before is kept.'
                : 'The text this file had before each save, newest first. The last ' . FileHistory::KEEP . ' are kept.'
                    . ($can(SubuserPermission::FileUpdate) ? ' Restore writes the chosen version back to the file. What the file holds now is kept as a version first. Unsaved changes in the editor are lost.' : ''))
            ->schema(fn (EditFiles $livewire) => $versions($livewire)->isEmpty() ? [] : [
                Radio::make('version')
                    ->label('Version')
                    ->required()
                    ->live()
                    ->options($versions($livewire)->mapWithKeys(fn (FileVersion $version) => [
                        $version->id => $version->created_at?->setTimezone($timezone())->format('j M Y, H:i')
                            . ', by ' . ($version->user->username ?? 'a deleted user')
                            . ', ' . convert_bytes_to_readable($version->size, 1),
                    ]))
                    ->afterStateUpdated(fn ($state, Set $set) => $set('preview', app(FileHistory::class)->find($server(), $livewire->path, (int) $state)?->content)),
                Textarea::make('preview')
                    ->label('Text of this version')
                    ->readOnly()
                    ->dehydrated(false)
                    ->rows(14)
                    ->extraInputAttributes(['wrap' => 'off', 'style' => 'font-family: monospace; font-size: 13px;']),
            ])
            ->fillForm(function (EditFiles $livewire) use ($server, $versions): array {
                $newest = $versions($livewire)->first();

                return ['version' => $newest?->id, 'preview' => $newest ? app(FileHistory::class)->find($server(), $livewire->path, $newest->id)?->content : null];
            })
            ->modalWidth('4xl')
            ->modalSubmitAction(fn (Action $action, EditFiles $livewire) => $can(SubuserPermission::FileUpdate) && $versions($livewire)->isNotEmpty() ? $action->label('Restore') : false)
            ->modalCancelActionLabel('Close')
            ->action(function (array $data, EditFiles $livewire) use ($server, $can, $timezone): void {
                abort_unless($can(SubuserPermission::FileUpdate), 403);

                $version = app(FileHistory::class)->find($server(), $livewire->path, (int) ($data['version'] ?? 0));
                if (!$version) {
                    Notification::make()->title('That version is no longer kept')->warning()->send();

                    return;
                }

                try {
                    app(FileHistory::class)->restore($server(), $livewire->path, $version, user());
                } catch (Throwable $exception) {
                    report($exception);
                    Notification::make()->title('Could not restore that version')->body('The node did not answer. Try again in a moment.')->danger()->send();

                    return;
                }

                $when = $version->created_at?->setTimezone($timezone())->format('j M Y, H:i');
                Activity::event('server:file.restore')->property('file', $livewire->path)->property('version', $version->created_at?->toIso8601String())->log();
                Notification::make()->title('Restored the version from ' . $when)->body($livewire->path)->success()->send();

                // Reload the editor so it shows the restored text.
                $url = EditFiles::getUrl(['path' => $livewire->path]);
                $livewire->redirect($url, FilamentView::hasSpaMode($url));
            });
    }

    private function purgeTrashHourly(): void
    {
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->call(fn () => app(Trash::class)->purgeExpired())
                ->hourly()
                ->name('dutc-files-purge-trash')
                // The lock lapses after 60 minutes (not the default 24 hours), so a crashed run skips only one purge.
                ->withoutOverlapping(60);
        });
    }
}
