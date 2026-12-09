<?php

namespace WindingDuke77\DutcServers\Providers;

use App\Enums\SubuserPermission;
use App\Filament\Server\Resources\Backups\BackupResource;
use App\Filament\Server\Resources\Subusers\SubuserResource;
use App\Models\ActivityLog;
use App\Models\Backup;
use App\Models\Server;
use App\Models\Subuser;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Throwable;

/** A Game column on backups, and reduced audit logging per subuser. */
class ServerExtrasProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Each can be turned off in Admin, Plugins, DUTC Servers, Settings.
        if (config('dutc-servers.list_extras')) {
            $this->registerBackupGame();
        }
        if (config('dutc-servers.reduced_logging')) {
            $this->registerReducedLogging();
        }
    }

    private function registerBackupGame(): void
    {
        Backup::created(function (Backup $backup): void {
            try {
                DB::table('dutc_servers_backup_games')->insert(['backup_id' => $backup->id, 'egg_name' => mb_substr((string) $backup->server?->egg?->name, 0, 191)]);
            } catch (Throwable $exception) {
                report($exception);
            }
        });

        BackupResource::modifyTable(function (Table $table): Table {
            // Pelican's size is the archive's, so say so.
            $table->getColumn('bytes')?->label('Compressed size');

            return $table->pushColumns([
                TextColumn::make('dutc_game')->label('Game')->placeholder('Unknown')
                    ->state(fn (Backup $backup) => DB::table('dutc_servers_backup_games')->where('backup_id', $backup->id)->value('egg_name')),
            ]);
        });
    }

    private function registerReducedLogging(): void
    {
        SubuserResource::modifyTable(fn (Table $table): Table => $table->pushColumns([
            ToggleColumn::make('dutc_reduced_logging')
                ->label('Reduced logging')
                ->tooltip('Keep this subuser\'s file reads, downloads and console commands in the audit log without their details.')
                ->state(fn (Subuser $subuser): bool => DB::table('dutc_servers_reduced_logging')->where('subuser_id', $subuser->id)->exists())
                // A subuser may not hide their own activity from the audit log.
                ->disabled(fn (Subuser $subuser): bool => !user()?->can(SubuserPermission::UserUpdate, $subuser->server) || $subuser->user_id === user()?->id)
                ->updateStateUsing(function (Subuser $subuser, bool $state): bool {
                    abort_unless(user()?->can(SubuserPermission::UserUpdate, $subuser->server) && $subuser->user_id !== user()?->id, 403);
                    $state
                        ? DB::table('dutc_servers_reduced_logging')->insertOrIgnore(['subuser_id' => $subuser->id, 'created_at' => now(), 'updated_at' => now()])
                        : DB::table('dutc_servers_reduced_logging')->where('subuser_id', $subuser->id)->delete();

                    return $state;
                }),
        ]));

        // The entry is kept (the log is append-only and an entry cannot be dropped cleanly), only its details go.
        ActivityLog::creating(function (ActivityLog $log): void {
            if (!in_array($log->event, config('dutc-servers.reduced_logging_events', []), true) || $log->actor_type !== (new User())->getMorphClass()) {
                return;
            }

            $server = Filament::getTenant() ?? request()->route('server');
            if (!$server instanceof Server) {
                return;
            }

            $reduced = DB::table('dutc_servers_reduced_logging')
                ->join('subusers', 'subusers.id', '=', 'dutc_servers_reduced_logging.subuser_id')
                ->where('subusers.server_id', $server->id)
                ->where('subusers.user_id', $log->actor_id)
                ->exists();

            if ($reduced) {
                $log->properties = collect(['details' => 'reduced']);
            }
        });
    }
}
