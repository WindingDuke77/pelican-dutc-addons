<?php

namespace WindingDuke77\DutcGames\Filament\Server\Pages;

use App\Facades\Activity;
use BackedEnum;
use Illuminate\Pagination\LengthAwarePaginator;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
use WindingDuke77\DutcGames\Games;
use WindingDuke77\DutcGames\Services\Umod;

/** Rust: uMod plugins in oxide/plugins, or carbon/plugins when the server runs Carbon. */
class RustPlugins extends ModManagerPage
{
    protected static string $tool = 'rust';

    protected static ?string $slug = 'rust-plugins';

    protected static string|BackedEnum|null $navigationIcon = 'tabler-plug';

    protected static ?string $navigationLabel = 'Plugins';

    public function getTitle(): string
    {
        return 'Plugins';
    }

    public function getSubheading(): string
    {
        $folder = $this->folder();
        // Unknown (node not answering) gives no hint; the table says the node did not answer.
        $installed = $this->framework()['installed'] ?? true;

        return "Plugins from uMod, saved in $folder. Oxide and Carbon load new and changed plugins by themselves, so a restart is not needed."
            . ($installed ? '' : ' Neither Oxide nor Carbon seems to be installed yet: choose one as the modding framework on the Startup page and restart the server once.');
    }

    protected function browseLabel(): string
    {
        return 'Browse uMod';
    }

    private function folder(): string
    {
        return $this->framework()['folder'] ?? 'oxide/plugins';
    }

    /**
     * Which framework the server has, from one listing of its top folder per request: a node that hangs then costs
     * one timeout, not one for each question. Null when the node did not answer.
     *
     * @return array{folder: string, installed: bool}|null
     */
    private function framework(): ?array
    {
        return once(function (): ?array {
            try {
                $top = collect(Games::list(Games::daemon($this->server(), 15), ''));
            } catch (Throwable) {
                return null;
            }
            $folder = fn (string $name) => $top->contains(fn ($entry) => ($entry['name'] ?? null) === $name && !($entry['file'] ?? true));

            return ['folder' => $folder('carbon') ? 'carbon/plugins' : 'oxide/plugins', 'installed' => $folder('carbon') || $folder('oxide')];
        });
    }

    protected function installedRows(): array
    {
        // The node already did not answer this request: say so now rather than wait for another timeout.
        if ($this->framework() === null) {
            throw new RuntimeException('The node did not answer.');
        }

        $daemon = Games::daemon($this->server(), 15);
        $files = collect(Games::list($daemon, $this->folder()))
            ->filter(fn ($entry) => ($entry['file'] ?? false) && str_ends_with((string) $entry['name'], '.cs') && Umod::validName(substr((string) $entry['name'], 0, -3)))
            ->map(fn ($entry) => substr((string) $entry['name'], 0, -3))
            ->sort()
            ->values();

        try {
            $latest = app(Umod::class)->find($files->all());
        } catch (Throwable) {
            $latest = [];
        }

        $rows = [];
        foreach ($files as $name) {
            try {
                $version = Umod::infoVersion((string) $daemon->getContent("/{$this->folder()}/$name.cs", 2 * 1024 * 1024));
            } catch (Throwable) {
                $version = null;
            }
            $plugin = $latest[$name] ?? null;
            $rows[$name] = [
                'name' => $name,
                'detail' => $plugin['title'] ?? 'Not found on uMod',
                'url' => $plugin['url'] ?? '',
                'version' => $version,
                'latest' => $plugin['version'] ?? null,
                'installed' => true,
                'update' => $version && filled($plugin['version'] ?? null) && version_compare($plugin['version'], $version, '>'),
            ];
        }

        return $rows;
    }

    protected function browseRows(string $search, int $page): LengthAwarePaginator
    {
        $result = app(Umod::class)->search($search, $page);
        $installed = collect(Games::list(Games::daemon($this->server(), 15), $this->folder()))->pluck('name')->all();

        $rows = [];
        foreach ($result['items'] as $plugin) {
            $rows[$plugin['name']] = [
                'name' => $plugin['title'],
                'detail' => trim(($plugin['author'] ? "By {$plugin['author']}. " : '') . $plugin['description']),
                'url' => $plugin['url'],
                'version' => null,
                'latest' => $plugin['version'] ?: null,
                'installed' => in_array("{$plugin['name']}.cs", $installed, true),
                'update' => false,
                'plugin' => $plugin['name'],
            ];
        }

        return new LengthAwarePaginator($rows, $result['total'], Umod::PER_PAGE, $page);
    }

    protected function installRow(array $row): string
    {
        // The row comes from the page's own lists; the name is checked again before it becomes a path or address.
        $name = (string) ($row['plugin'] ?? $row['name']);
        if (!Umod::validName($name)) {
            throw new InvalidArgumentException('That plugin name is not valid.');
        }

        $daemon = Games::daemon($this->server());
        Games::makeFolders($daemon, $this->folder());
        $url = "https://umod.org/plugins/$name.cs";
        $daemon->pull($url, '/' . $this->folder(), ['filename' => "$name.cs", 'foreground' => true]);
        Activity::event('server:file.pull')->property(['directory' => '/' . $this->folder(), 'url' => $url])->log();

        return "Saved $name.cs";
    }

    protected function removeRow(array $row): string
    {
        $name = (string) $row['name'];
        if (!Umod::validName($name)) {
            throw new InvalidArgumentException('That plugin name is not valid.');
        }

        Games::daemon($this->server(), 30)->deleteFiles('/' . $this->folder(), ["$name.cs"]);
        Activity::event('server:file.delete')->property(['directory' => '/' . $this->folder(), 'files' => "$name.cs"])->log();

        return "Removed $name.cs";
    }
}
