<?php

namespace WindingDuke77\DutcServers\Providers;

use App\Enums\TablerIcon;
use App\Filament\Server\Resources\Backups\BackupResource;
use App\Models\Backup;
use App\Models\Server;
use App\Models\Subuser;
use Filament\Tables\Table;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\ServiceProvider;
use Illuminate\Translation\Translator;
use WindingDuke77\DutcServers\Backups\BackupFiles;
use WindingDuke77\DutcServers\CrashWatch;
use WindingDuke77\DutcServers\ListTab;
use WindingDuke77\DutcServers\Filament\Server\Pages\BackupExplorer;
use WindingDuke77\DutcServers\Splitter;

class DutcServersPluginProvider extends ServiceProvider
{
    public function boot(): void
    {
        // splitter.create and splitter.delete, on the subuser form; owners and admins always have them.
        Subuser::registerCustomPermissions('splitter', ['create', 'delete'], 'dutc-servers::permissions', TablerIcon::ArrowsSplit, !config('dutc-servers.splitter.enabled'));

        // However a split server is deleted (its owner, an admin, a failed creation), its share goes back.
        Server::deleting(fn (Server $server) => Splitter::giveBack($server));

        BackupResource::modifyTable(fn (Table $table) => $table->pushRecordActions([BackupExplorer::exploreAction()]));
        Backup::deleted(fn (Backup $backup) => Cache::forget(BackupFiles::cacheKey($backup)));

        // Pelican's audit log reads its texts from the activity translations.
        $this->callAfterResolving('translator', function (Translator $translator): void {
            // Loaded first: lines added to a group that is not loaded yet would stop Pelican's own file from loading.
            $translator->load('*', 'activity', 'en');
            $translator->addLines([
                'activity.server.splitter.create' => 'Split off the new server <b>:name</b> (:memory MiB memory, :disk MiB disk, :cpu% CPU)',
                'activity.server.splitter.delete' => 'Deleted the split server <b>:name</b> and took its resources back',
                'activity.server.backup.explore-restore' => 'Restored <b>:path</b> from the <b>:name</b> backup into <b>:to</b>',
            ], 'en');
        });

        if (config('dutc-servers.list_tab')) {
            ListTab::register();
        }

        if (config('dutc-servers.crash_alerts')) {
            $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
                $schedule->call(fn () => app(CrashWatch::class)->run())
                    ->everyMinute()
                    ->name('dutc-servers-crash-watch')
                    // The lock lapses after 5 minutes, so a killed run cannot stop the watch for long.
                    ->withoutOverlapping(5);
            });
        }
    }
}
