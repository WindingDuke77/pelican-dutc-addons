<?php

namespace WindingDuke77\DutcTheme\Livewire;

use App\Models\Server;
use Illuminate\Contracts\View\View;
use WindingDuke77\DutcTheme\SlateStats;
use Livewire\Component;

/** Server name, address, status and usage at the top of the server sidebar, as in the old panel. */
class ServerSummary extends Component
{
    public Server $server;

    public function render(): View
    {
        return view('dutc-theme::server-summary', SlateStats::for($this->server));
    }
}
