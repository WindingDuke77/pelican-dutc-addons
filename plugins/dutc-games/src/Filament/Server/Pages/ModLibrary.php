<?php

namespace WindingDuke77\DutcGames\Filament\Server\Pages;

use App\Enums\SubuserPermission;
use App\Enums\TablerIcon;
use App\Filament\Server\Pages\Console;
use App\Models\Server;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use WindingDuke77\DutcGames\Models\Install;
use WindingDuke77\DutcGames\Models\LibraryMod;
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
            !$install && !in_array($id, static::installed($server), true) => 'That mod is not installed on this server',
            default => null,
        };
        if ($refusal) {
            Notification::make()->title($refusal)->danger()->send();

            return;
        }

        try {
            ModRunner::start($server, $mod, $install, user());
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

        return [
            'mods' => static::mods($server),
            'installed' => static::installed($server),
            'mayRun' => static::mayRun($server),
        ];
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

    /** @return list<int> */
    private static function installed(Server $server): array
    {
        return Install::query()->where('server_id', $server->id)->where('source', 'library')->pluck('project_id')->map(fn ($id) => (int) $id)->all();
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
