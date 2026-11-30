<?php

namespace WindingDuke77\DutcFiles\Filament\Server\Widgets;

use App\Enums\SubuserPermission;
use App\Filament\Server\Resources\Files\Pages\EditFiles;
use App\Filament\Server\Resources\Files\Pages\ListFiles;
use App\Models\Server;
use Filament\Facades\Filament;
use Filament\Widgets\Widget;
use WindingDuke77\DutcFiles\Models\FavouriteFile;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;

/** Starred files and folders beside the file list, as in the old panel's file manager. */
class QuickAccess extends Widget
{
    protected string $view = 'dutc-files::quick-access';

    protected int|string|array $columnSpan = 'full';

    #[Locked]
    public ?int $serverId = null;

    public function mount(): void
    {
        $this->serverId = Filament::getTenant()?->getKey();
    }

    #[On('dutc-favourite-files-changed')]
    public function refreshList(): void
    {
        // Re-renders with the new list.
    }

    public function remove(int $id): void
    {
        FavouriteFile::query()->where('user_id', user()?->id)->where('server_id', $this->serverId)->whereKey($id)->delete();
        $this->dispatch('dutc-favourite-files-changed');
    }

    public function clear(): void
    {
        FavouriteFile::query()->where('user_id', user()?->id)->where('server_id', $this->serverId)->delete();
        $this->dispatch('dutc-favourite-files-changed');
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $server = $this->serverId ? Server::query()->find($this->serverId) : null;

        if (!$server || !user()?->can(SubuserPermission::FileRead, $server)) {
            return ['items' => collect()];
        }

        $items = FavouriteFile::query()
            ->where('user_id', user()->id)
            ->where('server_id', $server->id)
            ->orderBy('path')
            ->get()
            ->map(fn (FavouriteFile $file) => [
                'id' => $file->id,
                'name' => basename($file->path),
                'path' => $file->path,
                'directory' => $file->is_directory,
                'url' => $file->is_directory
                    ? ListFiles::getUrl(['path' => $file->path], tenant: $server)
                    : EditFiles::getUrl(['path' => $file->path], tenant: $server),
            ]);

        return ['items' => $items];
    }
}
