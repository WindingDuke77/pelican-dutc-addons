<?php

namespace WindingDuke77\DutcGames\Filament\Server\Pages;

use App\Enums\SubuserPermission;
use App\Enums\TablerIcon;
use App\Filament\Server\Pages\Console;
use App\Models\Server;
use BackedEnum;
use DateTimeInterface;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use WindingDuke77\DutcGames\Models\Install;
use WindingDuke77\DutcGames\Models\LibraryMod;
use WindingDuke77\DutcGames\Services\BackupFirst;
use WindingDuke77\DutcGames\Services\ModRunner;

/** Mods an admin added in Admin, Mods, installed and uninstalled on this server with one click. */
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
        return 'Mods and plugins picked by the panel admin for this game. Stop the server first, then install or uninstall with one click.';
    }

    public static function canAccess(): bool
    {
        $server = Filament::getTenant();

        return $server instanceof Server && !$server->isInConflictState() && static::available() && (bool) user()?->can(SubuserPermission::FileRead, $server);
    }

    /** Checked once per request because the menu asks on every page. */
    private static function available(): bool
    {
        return once(fn () => class_exists(LibraryMod::class) && Schema::hasTable('dutc_mods'));
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess() && static::mods(Filament::getTenant())->isNotEmpty();
    }

    /** "Make a backup first", sent by the page; checked again before a backup is made. */
    public bool $backupFirst = false;

    public function mount(): void
    {
        $server = Filament::getTenant();
        $this->backupFirst = $server instanceof Server && BackupFirst::offered($server) && BackupFirst::refusalFor($server) === null;
    }

    public function install(int $id): void
    {
        $this->run($id, true);
    }

    public function uninstall(int $id): void
    {
        $this->run($id, false);
    }

    private function run(int $id, bool $install): void
    {
        $server = Filament::getTenant();
        abort_unless($server instanceof Server && static::mayRun($server), 403);

        // Only mods offered to this server's egg can be run.
        $mod = static::mods($server)->firstWhere('id', $id);
        $refusal = match (true) {
            !$mod => 'That mod is not offered for this server',
            !$install && !static::installs($server)->has($id) => 'That mod is not installed on this server',
            default => null,
        };
        if ($refusal) {
            Notification::make()->title($refusal)->danger()->send();

            return;
        }

        try {
            $backup = $install && $this->backupFirst && BackupFirst::offered($server);
            ModRunner::start($server, $mod, $install, user(), $backup ? 'Before mod install: ' . $mod->name : null);
        } catch (RuntimeException $exception) {
            report_if($exception->getPrevious() !== null, $exception);
            Notification::make()->title(($install ? 'Could not install ' : 'Could not uninstall ') . $mod->name)->body($exception->getMessage())->danger()->send();

            return;
        }

        Notification::make()->title(($install ? 'Installing ' : 'Uninstalling ') . $mod->name)->body('The console shows the script as it runs.')->success()->send();
        $this->redirect(Console::getUrl(panel: 'server', tenant: $server));
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $server = Filament::getTenant();
        $mods = static::mods($server);
        $installs = static::installs($server);

        return [
            'mods' => $mods,
            'installed' => $installs->keys()->map(fn ($id) => (int) $id)->all(),
            'outdated' => $mods->filter(fn (LibraryMod $mod) => static::scriptUpdated($mod->updated_at, $installs[$mod->id] ?? null))->pluck('id')->map(fn ($id) => (int) $id)->all(),
            'mayRun' => static::mayRun($server),
            'backupOffered' => BackupFirst::offered($server),
            'backupRefusal' => BackupFirst::offered($server) ? BackupFirst::refusalFor($server) : null,
        ];
    }

    /** An admin changed the mod after it was installed here, so its install script may be newer than what ran. */
    public static function scriptUpdated(?DateTimeInterface $changed, ?DateTimeInterface $installed): bool
    {
        return $changed !== null && $installed !== null && $changed > $installed;
    }

    /** The scripts may add, change and delete any of the server's files. */
    private static function mayRun(Server $server): bool
    {
        foreach ([SubuserPermission::FileCreate, SubuserPermission::FileUpdate, SubuserPermission::FileDelete] as $permission) {
            if (!user()?->can($permission, $server)) {
                return false;
            }
        }

        return true;
    }

    /** @return Collection<int, DateTimeInterface|null> mod id => when it was last installed here */
    private static function installs(Server $server): Collection
    {
        return Install::query()->where('server_id', $server->id)->where('source', 'library')->pluck('updated_at', 'project_id');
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
