<?php

namespace WindingDuke77\DutcServers\Livewire;

use App\Models\Server;
use Illuminate\Contracts\View\View;
use WindingDuke77\DutcServers\Models\FavouriteServer;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** The star beside a server's name. Favourites are per user and go to the top of the server list. */
class FavouriteStar extends Component
{
    #[Locked]
    public int $serverId;

    public bool $favourite = false;

    public function mount(Server $server): void
    {
        $this->serverId = $server->id;
        $this->favourite = FavouriteServer::query()->where('user_id', user()?->id)->where('server_id', $server->id)->exists();
    }

    public function toggle(): void
    {
        $user = user();
        abort_unless($user && $user->accessibleServers()->whereKey($this->serverId)->exists(), 403);

        $deleted = FavouriteServer::query()->where('user_id', $user->id)->where('server_id', $this->serverId)->delete();

        if (!$deleted) {
            FavouriteServer::query()->create(['user_id' => $user->id, 'server_id' => $this->serverId]);
        }

        $this->favourite = !$deleted;
        $this->dispatch('dutc-favourites-changed');
    }

    public function render(): View
    {
        return view('dutc-servers::favourite-star');
    }
}
