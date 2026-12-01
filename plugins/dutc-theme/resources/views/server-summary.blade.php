<div wire:poll.10s class="slate-summary">
    <div class="slate-summary-head">
        <div class="slate-summary-title">
            <span class="slate-summary-name" title="{{ $server->name }}">
                @if (config('dutc-servers.favourites') && config('dutc-theme.favourites'))
                    @livewire('dutc-favourite-star', ['server' => $server], key('dutc-sidebar-star-' . $server->id))
                @endif
                {{ $server->name }}
            </span>
            <span class="slate-summary-addr" title="{{ $address }}">{{ $address }}</span>
        </div>
        <span class="slate-pill slate-{{ $tone }}">
            <span class="slate-dot"><span></span></span>{{ $statusLabel }}
        </span>
    </div>
    <dl class="slate-summary-stats">
        <div><x-filament::icon icon="tabler-gauge" class="slate-ico" /><dt>CPU</dt><dd>{{ $cpuShort }}</dd></div>
        <div><x-filament::icon icon="tabler-device-sd-card" class="slate-ico" /><dt>RAM</dt><dd>{{ $memoryShort }}</dd></div>
        <div><x-filament::icon icon="tabler-database" class="slate-ico" /><dt>Disk</dt><dd>{{ $diskShort }}</dd></div>
        <div><x-filament::icon icon="tabler-users" class="slate-ico" /><dt>Players</dt><dd>{{ $playersShort }}</dd></div>
    </dl>
</div>
