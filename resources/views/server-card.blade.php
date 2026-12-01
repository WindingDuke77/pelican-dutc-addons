{{-- Slate theme: the old panel's server card. Rendered by overrides/livewire/server-entry.blade.php. --}}
@php
    $stats = \WindingDuke77\DutcTheme\SlateStats::for($server);
    $consoleUrl = \App\Filament\Server\Pages\Console::getUrl(panel: 'server', tenant: $server);
    // Root Admin, or a role allowed to edit this server; anyone else manages it from the server's own settings.
    $manageUrl = user()?->can('update server', $server)
        ? \App\Filament\Admin\Resources\Servers\Pages\EditServer::getUrl(['record' => $server], panel: 'admin')
        : \App\Filament\Server\Pages\Settings::getUrl(panel: 'server', tenant: $server);
@endphp
<div wire:poll.15s
     class="slate-server slate-{{ $stats['tone'] }}"
     x-on:click="{{ $component->redirectUrl() }}"
     x-on:auxclick.prevent="if ($event.button === 1) {{ $component->redirectUrl(true) }}">
    <div class="slate-server-glow" aria-hidden="true"></div>

    <div class="slate-server-head">
        <span class="slate-dot" title="{{ $stats['statusLabel'] }}"><span></span></span>
        @if (config('dutc-servers.favourites') && config('dutc-theme.favourites'))
            @livewire('dutc-favourite-star', ['server' => $server], key('dutc-star-' . $server->id))
        @endif
        <div class="slate-server-title">
            <div class="slate-server-line">
                <a href="{{ $consoleUrl }}" class="slate-server-name" x-on:click.stop>{{ $server->name }}</a>
                <span class="slate-server-id">{{ $server->uuid_short }}</span>
            </div>
            <div class="slate-server-addr" title="{{ $stats['address'] }} on {{ $server->node->name }}">
                <span>{{ $stats['address'] }}</span>
                on {{ $server->node->name }}
            </div>
        </div>
        <div class="slate-server-actions" x-on:click.stop>
            <a href="{{ $consoleUrl }}" title="Console" aria-label="Console">
                <x-filament::icon icon="tabler-terminal-2" class="slate-ico" />
            </a>
            <a href="{{ $manageUrl }}" title="Manage" aria-label="Manage">
                <x-filament::icon icon="tabler-tool" class="slate-ico" />
            </a>
        </div>
    </div>

    <div class="slate-server-stats">
        <p><x-filament::icon icon="tabler-gauge" class="slate-ico" /><span>{{ $stats['cpu'] }}</span></p>
        <p><x-filament::icon icon="tabler-device-sd-card" class="slate-ico" /><span>{{ $stats['memory'] }}</span></p>
        <p><x-filament::icon icon="tabler-database" class="slate-ico" /><span>{{ $stats['disk'] }}</span></p>
        @if ($stats['players'] !== null)
            <p><x-filament::icon icon="tabler-user" class="slate-ico" /><span>{{ $stats['players'] }}</span></p>
        @endif
    </div>
</div>
