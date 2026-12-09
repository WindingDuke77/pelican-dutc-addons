<?php

namespace WindingDuke77\DutcFiles\Providers;

use App\Filament\Server\Resources\Files\Pages\ListFiles;
use App\Models\Backup;
use App\Models\Server;
use Filament\Facades\Filament;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use WindingDuke77\DutcFiles\Filament\Server\Pages\DutcListFiles;
use WindingDuke77\DutcFiles\Filament\Server\Widgets\QuickAccess;
use WindingDuke77\DutcFiles\Services\Trash;
use Livewire\Livewire;

class DutcFilesPluginProvider extends ServiceProvider
{
    public function boot(): void
    {
        Livewire::component('dutc-list-files', DutcListFiles::class);
        Livewire::component('dutc-quick-access', QuickAccess::class);
        Livewire::component('dutc-folder-tree', \WindingDuke77\DutcFiles\Filament\Server\Widgets\FolderTree::class);

        $this->swapFileManager();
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
