<?php

namespace WindingDuke77\DutcGames\Filament\Server\Pages;

use App\Enums\SubuserPermission;
use App\Enums\TablerIcon;
use App\Facades\Activity;
use App\Models\Server;
use App\Repositories\Daemon\DaemonFileRepository;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use WindingDuke77\DutcGames\Models\LibraryMod;
use Throwable;

/** Mods an admin added in Admin, Mods (DUTC Admin add-on), installable on this server with one click. */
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

        if (!str_starts_with($mod->download_url, 'https://') || !LibraryMod::safePath($mod->folder) || !LibraryMod::safePath($mod->file_name)) {
            Notification::make()->title('This mod is set up wrongly; ask the admin to check it')->danger()->send();

            return;
        }

        try {
            $daemon = (new DaemonFileRepository())->setServer($server);
            $parts = explode('/', trim($mod->folder, '/'));
            $path = '';
            foreach ($parts as $part) {
                $exists = collect($daemon->getDirectory('/' . $path))->contains(fn ($entry) => ($entry['name'] ?? null) === $part);
                if (!$exists) {
                    $daemon->createDirectory($part, '/' . $path);
                }
                $path = ltrim($path . '/' . $part, '/');
            }

            // Wings answers only when the download ends; Pelican's default 15 seconds is too short for big mods.
            // 300 matches fastcgi_read_timeout in Pelican's nginx guide (same helper as DUTC Files' GitImporter).
            (new class extends DaemonFileRepository {
                public function getHttpClient(array $headers = []): PendingRequest
                {
                    return parent::getHttpClient($headers)->timeout(300);
                }
            })->setServer($server)->pull($mod->download_url, '/' . $path, ['filename' => $mod->file_name, 'foreground' => true]);
        } catch (Throwable $exception) {
            report($exception);
            Notification::make()->title("Could not install {$mod->name}")->body('The download failed. Ask the admin to check the mod\'s address.')->danger()->send();

            return;
        }

        Activity::event('server:file.pull')->property(['directory' => '/' . $path, 'url' => $mod->download_url, 'mod' => $mod->name])->log();
        Notification::make()->title("Installed {$mod->name}")->body("Saved as {$path}/{$mod->file_name}. Restart the server to load it.")->success()->send();
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $server = Filament::getTenant();

        return [
            'mods' => static::mods($server),
            'canInstall' => $server instanceof Server && (bool) user()?->can(SubuserPermission::FileCreate, $server),
        ];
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
