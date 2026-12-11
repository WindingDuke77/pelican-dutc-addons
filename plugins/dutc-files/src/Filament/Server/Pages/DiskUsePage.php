<?php

namespace WindingDuke77\DutcFiles\Filament\Server\Pages;

use App\Enums\SubuserPermission;
use App\Filament\Server\Resources\Files\Pages\ListFiles;
use App\Models\Server;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Livewire\Attributes\Url;
use Throwable;
use WindingDuke77\DutcFiles\Services\DiskUse;

/** Disk use: the biggest folders and files under a folder. */
class DiskUsePage extends Page
{
    protected static ?string $slug = 'disk-use';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'dutc-files::disk-use';

    #[Url]
    public string $path = '/';

    /** @var array{folders: array<int, array{path: string, size: int}>, files: array<int, array{path: string, size: int}>, total: int, count: int, unread: int, notes: array<int, string>, at: string}|null */
    public ?array $found = null;

    public bool $failed = false;

    public function getTitle(): string
    {
        return 'Disk use';
    }

    public function getSubheading(): ?string
    {
        return 'The biggest folders and files in ' . $this->folder() . ' and the folders below it. A folder\'s size counts everything inside it.';
    }

    public static function canAccess(): bool
    {
        $server = Filament::getTenant();

        return config('dutc-files.disk_use') && $server instanceof Server && (bool) user()?->can(SubuserPermission::FileRead, $server);
    }

    /** Called once the page is on screen, so the walk does not hold up the page itself. */
    public function measure(): void
    {
        try {
            $this->found = app(DiskUse::class)->run($this->server(), $this->folder());
            $this->failed = false;
        } catch (Throwable $exception) {
            report($exception);
            $this->failed = true;
        }
    }

    public function folderUrl(string $folder): string
    {
        return ListFiles::getUrl(['path' => $folder], tenant: $this->server());
    }

    public function filesUrl(): string
    {
        return $this->folderUrl($this->folder());
    }

    /** The folder from the address: always absolute, never above the server folder. */
    public function folder(): string
    {
        $path = '/' . trim(str_replace('\\', '/', $this->path), '/');

        return str_contains($path, '..') ? '/' : $path;
    }

    private function server(): Server
    {
        /** @var Server */
        return Filament::getTenant();
    }
}
