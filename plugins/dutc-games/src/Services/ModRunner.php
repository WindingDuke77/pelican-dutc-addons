<?php

namespace WindingDuke77\DutcGames\Services;

use App\Enums\ServerState;
use App\Facades\Activity;
use App\Models\Server;
use App\Models\User;
use App\Repositories\Daemon\DaemonServerRepository;
use Filament\Notifications\Notification;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use RuntimeException;
use WindingDuke77\DutcGames\Games;
use WindingDuke77\DutcGames\Models\Install;
use WindingDuke77\DutcGames\Models\LibraryMod;
use WindingDuke77\DutcGames\Models\Run;

/**
 * Runs a mod's bash script on a server through Wings' installer: a separate container with the server's files in
 * /mnt/server, as for an egg's install script. Wings asks the panel which script to run (ModInstallController).
 *
 * A waiting run must never be lost between the request and that question: Wings would get the egg's script instead and
 * reinstall the game. So a run only stops waiting when Wings reports back, or when a real reinstall starts
 * (ModsProvider), which must get the egg's script.
 */
final class ModRunner
{
    public const KIND = 'mod';

    /** Presets mark what the admin must fill in with this; a script that still has it is not saved or run. */
    public const PLACEHOLDER = 'PASTE-ADDRESS-HERE';

    public static function usable(?string $script): bool
    {
        return filled($script) && !str_contains($script, self::PLACEHOLDER);
    }

    public static function waiting(Server $server): ?Run
    {
        $run = Run::for($server->id, self::KIND);

        return $run?->status === 'running' ? $run : null;
    }

    /** @throws RuntimeException with a message for the user */
    /** @param string|null $backupName when set, a backup with this name is started first, see BackupFirst */
    public static function start(Server $server, LibraryMod $mod, bool $install, User $user, ?string $backupName = null): void
    {
        $script = $install ? $mod->install_script : $mod->uninstall_script;
        if (!self::usable($script)) {
            throw new RuntimeException('This mod is not set up fully. Ask the admin to check it.');
        }
        // Wings would report success without running anything.
        if ($server->skip_scripts) {
            throw new RuntimeException('Scripts are turned off for this server (Run Install Script is set to Skip). Ask the admin.');
        }
        if ($server->isInConflictState()) {
            throw new RuntimeException('The server is busy or not available right now.');
        }
        Games::requireStopped($server);

        // After the checks, so a refused run does not use a backup slot.
        if ($backupName !== null) {
            BackupFirst::make($server, $backupName);
        }

        // One query, so two clicks cannot both start.
        if (!Server::query()->whereKey($server->id)->whereNull('status')->update(['status' => ServerState::Installing])) {
            throw new RuntimeException('The server is busy or not available right now.');
        }

        Run::query()->updateOrCreate(['server_id' => $server->id, 'kind' => self::KIND], [
            'status' => 'running', 'error' => null, 'started_at' => now(), 'finished_at' => null,
            'data' => ['mod_id' => $mod->id, 'name' => $mod->name, 'install' => $install, 'user_id' => $user->id, 'script' => $script],
        ]);

        try {
            app(DaemonServerRepository::class)->setServer($server)->reinstall();
        } catch (RequestException $exception) {
            // A clear no: nothing will run.
            Run::finish($server->id, self::KIND, null, 'refused');
            self::release($server);

            throw new RuntimeException('The node refused. Wait for the server to finish what it is doing, then try again.', 0, $exception);
        } catch (ConnectionException $exception) {
            // Wings may still have got the request, so the run keeps waiting (see above).
            self::release($server);

            throw new RuntimeException('The node did not answer. Check the server before you try again.', 0, $exception);
        }

        Activity::event('server:console.command')->subject($server)->property('command', 'Mod Library: ' . ($install ? 'install ' : 'uninstall ') . $mod->name)->log();
    }

    /** Wings' report; false when no mod script was waiting on this server. */
    public static function finish(Server $server, bool $successful): bool
    {
        if (!($run = self::waiting($server))) {
            return false;
        }

        Run::finish($server->id, self::KIND, null, $successful ? null : 'failed');
        self::release($server);

        ['mod_id' => $modId, 'name' => $name, 'install' => $install, 'user_id' => $userId] = $run->data;
        $key = ['server_id' => $server->id, 'source' => 'library', 'project_id' => $modId];
        // Also after a failed install, so what it left behind can be uninstalled.
        if ($install && LibraryMod::query()->whereKey($modId)->exists()) {
            $row = Install::query()->updateOrCreate($key, ['name' => $name, 'folder' => '', 'file_name' => '', 'file_id' => 0]);
            // An unchanged row is not saved, so touch it: that clears "Script updated" in the Mod Library. A failed run keeps it.
            if ($successful) {
                $row->touch();
            }
        } elseif (!$install && $successful) {
            Install::query()->where($key)->delete();
        }

        if ($user = User::query()->find($userId)) {
            Notification::make()
                ->status($successful ? 'success' : 'danger')
                ->title(($install ? 'Installing ' : 'Uninstalling ') . $name . ($successful ? ' is done' : ' failed'))
                ->body($server->name . ($successful ? '. Start the server to use the change.' : '. The script stopped with an error. Ask the admin to check it.'))
                ->sendToDatabase($user);
        }

        return true;
    }

    private static function release(Server $server): void
    {
        Server::query()->whereKey($server->id)->where('status', ServerState::Installing)->update(['status' => null]);
    }
}
