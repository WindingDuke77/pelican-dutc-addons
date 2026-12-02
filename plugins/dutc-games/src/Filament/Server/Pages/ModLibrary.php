<?php

namespace WindingDuke77\DutcGames\Filament\Server\Pages;

use App\Enums\SubuserPermission;
use App\Enums\TablerIcon;
use App\Facades\Activity;
use App\Models\Server;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
use WindingDuke77\DutcGames\Games;
use WindingDuke77\DutcGames\Models\Install;
use WindingDuke77\DutcGames\Models\LibraryMod;
use WindingDuke77\DutcGames\Services\ModScript;

/** Mods an admin added in Admin, Mods (DUTC Admin add-on), installed and uninstalled on this server with one click. */
class ModLibrary extends Page
{
    protected static ?string $slug = 'mod-library';

    protected static string|BackedEnum|null $navigationIcon = TablerIcon::Puzzle;

    protected string $view = 'dutc-games::mod-library';

    // After Pelican's own pages (see GamePage).
    protected static ?int $navigationSort = 20;

    public static function getNavigationLabel(): string
    {
        return 'Mod Library';
    }

    public function getTitle(): string
    {
        return 'Mod Library';
    }

    public function getSubheading(): ?string
    {
        return 'Mods and plugins picked by the panel admin for this game. Install downloads the file straight onto the server.';
    }

    public static function canAccess(): bool
    {
        $server = Filament::getTenant();

        return $server instanceof Server && static::available() && (bool) user()?->can(SubuserPermission::FileRead, $server);
    }

    /** The mods list belongs to the DUTC Admin add-on; checked once per request because the menu asks on every page. */
    private static function available(): bool
    {
        return once(fn () => class_exists(LibraryMod::class) && Schema::hasTable('dutc_mods'));
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess() && static::mods(Filament::getTenant())->isNotEmpty();
    }

    public function install(int $id): void
    {
        $server = Filament::getTenant();
        abort_unless($server instanceof Server && user()?->can(SubuserPermission::FileCreate, $server), 403);

        // Only mods offered to this server's egg can be installed.
        $mod = static::mods($server)->firstWhere('id', $id);
        if (!$mod) {
            Notification::make()->title('That mod is not offered for this server')->danger()->send();

            return;
        }

        $steps = static::steps($mod->install_script);
        if ($steps === null || !str_starts_with($mod->download_url, 'https://') || !LibraryMod::safePath($mod->folder) || !LibraryMod::safePath($mod->file_name)) {
            Notification::make()->title('This mod is set up wrongly; ask the admin to check it')->danger()->send();

            return;
        }
        if (!static::may($server, ModScript::permissions($steps))) {
            Notification::make()->title("You may not install {$mod->name}")->body('Its install steps need permissions you do not have on this server.')->danger()->send();

            return;
        }

        $path = trim($mod->folder, '/');
        try {
            // Wings answers only when the download ends, so Games::daemon waits longer than Pelican's 15 seconds.
            $daemon = Games::daemon($server);
            Games::makeFolders($daemon, $path);
            $daemon->pull($mod->download_url, '/' . $path, ['filename' => $mod->file_name, 'foreground' => true]);
        } catch (Throwable $exception) {
            report($exception);
            Notification::make()->title("Could not install {$mod->name}")->body('The download failed. Ask the admin to check the mod\'s address.')->danger()->send();

            return;
        }

        // Remembered from here on, so Uninstall is offered even when a later step fails.
        Install::query()->updateOrCreate(
            ['server_id' => $server->id, 'source' => 'library', 'project_id' => $mod->id],
            ['name' => $mod->name, 'folder' => $path, 'file_name' => $mod->file_name, 'file_id' => 0],
        );
        Activity::event('server:file.pull')->property(['directory' => '/' . $path, 'url' => $mod->download_url, 'mod' => $mod->name])->log();

        try {
            $note = ModScript::run($server, $steps);
        } catch (RuntimeException $exception) {
            Notification::make()->title("{$mod->name} was downloaded, but its install steps did not finish")->body($exception->getMessage() . ' Ask the admin to check the mod.')->danger()->send();

            return;
        }

        Notification::make()->title("Installed {$mod->name}")->body("Saved as {$path}/{$mod->file_name}. Restart the server to load it.$note")->success()->send();
    }

    public function uninstall(int $id): void
    {
        $server = Filament::getTenant();
        abort_unless($server instanceof Server && user()?->can(SubuserPermission::FileDelete, $server), 403);

        $mod = static::mods($server)->firstWhere('id', $id);
        $install = $mod ? Install::query()->where('server_id', $server->id)->where('source', 'library')->where('project_id', $mod->id)->first() : null;
        if (!$install) {
            Notification::make()->title('That mod is not installed on this server')->danger()->send();

            return;
        }

        // Where the file went at install time, in case the admin changed the mod since.
        $file = "{$install->folder}/{$install->file_name}";
        $steps = static::steps($mod->uninstall_script);
        if ($steps === null || !Games::safePath($file)) {
            Notification::make()->title('This mod is set up wrongly; ask the admin to check it')->danger()->send();

            return;
        }
        if (!static::may($server, ModScript::permissions($steps))) {
            Notification::make()->title("You may not uninstall {$mod->name}")->body('Its uninstall steps need permissions you do not have on this server.')->danger()->send();

            return;
        }

        try {
            $note = ModScript::run($server, $steps);
            // Its own file last: an install step may already have moved or unpacked it, which is fine.
            $daemon = Games::daemon($server, 30);
            if (collect(Games::list($daemon, dirname($file)))->contains(fn ($entry) => ($entry['name'] ?? null) === basename($file))) {
                $daemon->deleteFiles('/' . dirname($file), [basename($file)]);
            }
        } catch (RuntimeException $exception) {
            Notification::make()->title("Could not uninstall {$mod->name}")->body($exception->getMessage() . ' Ask the admin to check the mod.')->danger()->send();

            return;
        } catch (Throwable $exception) {
            report($exception);
            Notification::make()->title("Could not uninstall {$mod->name}")->body('The node did not answer. Try again in a minute.')->danger()->send();

            return;
        }

        $install->delete();
        Activity::event('server:file.delete')->property(['directory' => '/' . dirname($file), 'files' => [basename($file)], 'mod' => $mod->name])->log();
        Notification::make()->title("Uninstalled {$mod->name}")->body("Restart the server to unload it.$note")->success()->send();
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $server = Filament::getTenant();
        $mods = static::mods($server);
        $installed = $mods->isEmpty() ? [] : Install::query()->where('server_id', $server->id)->where('source', 'library')->pluck('project_id')->map(fn ($id) => (int) $id)->all();
        $can = fn (SubuserPermission $base, ?string $script) => user()?->can($base, $server) && static::may($server, ModScript::permissions(static::steps($script) ?? []));

        return [
            'mods' => $mods,
            'installed' => $installed,
            'canInstall' => $mods->mapWithKeys(fn (LibraryMod $mod) => [$mod->id => $can(SubuserPermission::FileCreate, $mod->install_script)])->all(),
            'canUninstall' => $mods->mapWithKeys(fn (LibraryMod $mod) => [$mod->id => $can(SubuserPermission::FileDelete, $mod->uninstall_script)])->all(),
        ];
    }

    /** @return list<array{step: string, values: list<string>}>|null null when the admin's script is not valid */
    private static function steps(?string $script): ?array
    {
        try {
            return ModScript::parse($script);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    /** @param list<SubuserPermission> $permissions */
    private static function may(Server $server, array $permissions): bool
    {
        foreach ($permissions as $permission) {
            if (!user()?->can($permission, $server)) {
                return false;
            }
        }

        return true;
    }

    /** @return Collection<int, LibraryMod> */
    private static function mods(?Server $server): Collection
    {
        if (!$server || !static::available()) {
            return collect();
        }

        return once(fn () => LibraryMod::query()->orderBy('name')->get()->filter(function (LibraryMod $mod) use ($server) {
            $eggs = array_map('intval', (array) $mod->egg_ids);

            return !$eggs || in_array((int) $server->egg_id, $eggs, true);
        })->values());
    }
}
