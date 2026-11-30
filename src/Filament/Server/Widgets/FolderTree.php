<?php

namespace WindingDuke77\DutcFiles\Filament\Server\Widgets;

use App\Enums\SubuserPermission;
use App\Filament\Server\Resources\Files\Pages\ListFiles;
use App\Models\Server;
use App\Repositories\Daemon\DaemonFileRepository;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Widgets\Widget;
use Livewire\Attributes\Locked;
use Throwable;

/** A folder tree beside the file list; folders load as they are opened. */
class FolderTree extends Widget
{
    // Each open folder is one Wings request per render, so keep the number bounded.
    private const MAX_OPEN = 40;

    protected string $view = 'dutc-files::folder-tree';

    protected int|string|array $columnSpan = 'full';

    #[Locked]
    public ?int $serverId = null;

    /** @var array<string, bool> folders the user has opened, by path */
    public array $open = ['' => true];

    public function mount(): void
    {
        $this->serverId = Filament::getTenant()?->getKey();
    }

    public function toggle(string $path): void
    {
        $path = $this->clean($path);
        if ($path === null) {
            return;
        }

        if (!($this->open[$path] ?? false) && count(array_filter($this->open)) >= self::MAX_OPEN) {
            Notification::make()->title('Close a folder first')->body('The tree keeps up to ' . self::MAX_OPEN . ' folders open.')->warning()->send();

            return;
        }

        $this->open[$path] = !($this->open[$path] ?? false);
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $server = $this->serverId ? Server::query()->find($this->serverId) : null;

        if (!$server || !user()?->can(SubuserPermission::FileRead, $server)) {
            return ['tree' => [], 'server' => null];
        }

        // The list itself is client state, so trim anything past the limit before using it.
        $this->open = array_slice(array_filter($this->open), 0, self::MAX_OPEN, true) + ['' => true];
        $daemon = (new DaemonFileRepository())->setServer($server);
        $build = function (string $path, int $depth) use (&$build, $daemon): array {
            if ($depth > 8 || !($this->open[$path] ?? false)) {
                return [];
            }

            try {
                $entries = $daemon->getDirectory('/' . $path);
            } catch (Throwable) {
                return [];
            }

            return collect(is_array($entries) ? $entries : [])
                ->filter(fn ($entry) => is_array($entry) && empty($entry['file']) && ($entry['name'] ?? '') !== \WindingDuke77\DutcFiles\Services\Trash::ROOT)
                ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
                ->map(function (array $entry) use ($path, $depth, $build) {
                    $child = ltrim($path . '/' . $entry['name'], '/');

                    return ['name' => $entry['name'], 'path' => $child, 'open' => (bool) ($this->open[$child] ?? false), 'children' => $build($child, $depth + 1)];
                })
                ->values()
                ->all();
        };

        return ['tree' => $build('', 0), 'server' => $server];
    }

    public function urlFor(string $path, Server $server): string
    {
        return ListFiles::getUrl(['path' => $path], tenant: $server);
    }

    /** Folder paths come from the browser, so only plain relative paths inside the server are accepted. */
    private function clean(string $path): ?string
    {
        $path = trim($path, '/');

        foreach (explode('/', $path) as $part) {
            if ($part === '..' || $part === '.' || str_contains($part, "\0")) {
                return null;
            }
        }

        return $path;
    }
}
