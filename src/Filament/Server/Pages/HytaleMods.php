<?php

namespace WindingDuke77\DutcGames\Filament\Server\Pages;

use App\Facades\Activity;
use BackedEnum;
use Illuminate\Pagination\LengthAwarePaginator;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
use WindingDuke77\DutcGames\Games;
use WindingDuke77\DutcGames\Models\Install;
use WindingDuke77\DutcGames\Services\CurseForge;

/** Hytale: mods from CurseForge. Their file names change with each version, so installs are remembered. */
class HytaleMods extends ModManagerPage
{
    protected static string $tool = 'hytale';

    protected static ?string $slug = 'hytale-mods';

    protected static string|BackedEnum|null $navigationIcon = 'tabler-puzzle';

    protected static ?string $navigationLabel = 'Mods';

    public static function canAccess(): bool
    {
        return parent::canAccess() && CurseForge::configured();
    }

    public function getTitle(): string
    {
        return 'Mods';
    }

    public function getSubheading(): string
    {
        return 'Mods from CurseForge, saved in ' . implode(' and ', $this->folders()) . '. Restart the server to load new or updated mods.';
    }

    protected function browseLabel(): string
    {
        return 'Browse CurseForge';
    }

    /** @return array<int, string> class id => folder, only folders that are safe paths */
    private function folders(): array
    {
        return array_filter(array_map(fn ($folder) => trim((string) $folder, '/'), (array) config('dutc-games.hytale.classes')), fn ($folder) => Games::safePath($folder));
    }

    protected function installedRows(): array
    {
        $installs = Install::query()->where('server_id', $this->server()->id)->where('source', 'curseforge')->orderBy('name')->get();
        try {
            $projects = app(CurseForge::class)->projects($installs->pluck('project_id')->map(fn ($id) => (int) $id)->all());
        } catch (Throwable) {
            $projects = [];
        }

        $daemon = Games::daemon($this->server(), 15);
        $rows = [];
        $tracked = [];
        foreach ($installs as $install) {
            $newest = $projects[$install->project_id]['file'] ?? null;
            $tracked[] = "{$install->folder}/{$install->file_name}";
            $rows["i{$install->id}"] = [
                'name' => $install->name,
                'detail' => "{$install->folder}/{$install->file_name}",
                'url' => $projects[$install->project_id]['url'] ?? '',
                'version' => $install->file_name,
                'latest' => $newest['label'] ?? null,
                'installed' => true,
                'update' => $newest && $newest['id'] !== (int) $install->file_id,
                'project' => (int) $install->project_id,
                'install' => $install->id,
            ];
        }

        // Files someone put there by hand can be removed here, but not updated.
        foreach (array_unique($this->folders()) as $folder) {
            foreach (Games::list($daemon, $folder) as $entry) {
                $name = (string) ($entry['name'] ?? '');
                if (($entry['file'] ?? false) && Games::safeName($name) && !in_array("$folder/$name", $tracked, true)) {
                    $rows["f:$folder/$name"] = ['name' => $name, 'detail' => "$folder/$name, added by hand", 'url' => '', 'version' => null, 'latest' => null, 'installed' => true, 'update' => false, 'folder' => $folder, 'file' => $name];
                }
            }
        }

        return $rows;
    }

    protected function browseRows(string $search, int $page): LengthAwarePaginator
    {
        $result = app(CurseForge::class)->search($search, $page, 10);
        $installed = Install::query()->where('server_id', $this->server()->id)->where('source', 'curseforge')->pluck('file_id', 'project_id');

        $rows = [];
        foreach ($result['items'] as $project) {
            $rows["p{$project['id']}"] = [
                'name' => $project['name'],
                'detail' => trim(($project['author'] ? "By {$project['author']}. " : '') . $project['summary']),
                'url' => $project['url'],
                'version' => null,
                'latest' => $project['file']['label'] ?? null,
                'installed' => $installed->has($project['id']),
                'update' => $installed->has($project['id']) && $project['file'] && $project['file']['id'] !== (int) $installed[$project['id']],
                'project' => $project['id'],
            ];
        }

        return new LengthAwarePaginator($rows, $result['total'], 10, $page);
    }

    protected function installRow(array $row): string
    {
        $project = app(CurseForge::class)->projects([(int) $row['project']])[(int) $row['project']] ?? throw new RuntimeException('CurseForge does not have that mod any more.');
        $file = $project['file'] ?? throw new RuntimeException('That mod has no file to download.');
        $folder = $this->folders()[$project['class']] ?? throw new RuntimeException('This panel does not install that kind of CurseForge project.');

        if (!$file['url']) {
            throw new RuntimeException("The author only allows downloads from the CurseForge website: {$project['url']}");
        }
        if (!Games::allowedUrl($file['url'], ['forgecdn.net']) || !Games::safeName($file['name'])) {
            throw new InvalidArgumentException('CurseForge sent a download that does not look right, so nothing was saved.');
        }

        $daemon = Games::daemon($this->server());
        Games::makeFolders($daemon, $folder);
        $daemon->pull($file['url'], "/$folder", ['filename' => $file['name'], 'foreground' => true]);
        Activity::event('server:file.pull')->property(['directory' => "/$folder", 'url' => $file['url']])->log();

        $previous = Install::query()->where('server_id', $this->server()->id)->where('source', 'curseforge')->where('project_id', $project['id'])->first();
        if ($previous && "{$previous->folder}/{$previous->file_name}" !== "$folder/{$file['name']}") {
            $daemon->deleteFiles("/{$previous->folder}", [$previous->file_name]);
        }

        Install::query()->updateOrCreate(
            ['server_id' => $this->server()->id, 'source' => 'curseforge', 'project_id' => $project['id']],
            ['name' => $project['name'], 'folder' => $folder, 'file_name' => $file['name'], 'file_id' => $file['id']],
        );

        return "Saved {$file['name']}. Restart the server to load it.";
    }

    protected function removeRow(array $row): string
    {
        $install = isset($row['install']) ? Install::query()->where('server_id', $this->server()->id)->find($row['install']) : null;
        [$folder, $file] = $install ? [$install->folder, $install->file_name] : [(string) ($row['folder'] ?? ''), (string) ($row['file'] ?? '')];

        if (!Games::safePath($folder) || !Games::safeName($file)) {
            throw new InvalidArgumentException('That file name is not valid.');
        }

        Games::daemon($this->server(), 30)->deleteFiles("/$folder", [$file]);
        $install?->delete();
        Activity::event('server:file.delete')->property(['directory' => "/$folder", 'files' => $file])->log();

        return "Removed $file";
    }
}
