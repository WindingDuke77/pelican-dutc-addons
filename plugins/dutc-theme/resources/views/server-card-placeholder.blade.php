{{-- Slate theme: loading state of the server card, same shape as the card itself. --}}
<div class="slate-server slate-pending slate-loading"
     x-on:click="{{ $component->redirectUrl() }}"
     x-on:auxclick.prevent="if ($event.button === 1) {{ $component->redirectUrl(true) }}">
    <div class="slate-server-glow" aria-hidden="true"></div>

    <div class="slate-server-head">
        <span class="slate-dot" title="{{ trans('server/dashboard.loading') }}"><span></span></span>
        <div class="slate-server-title">
            <div class="slate-server-line">
                <span class="slate-server-name">{{ $server->name }}</span>
                <span class="slate-server-id">{{ $server->uuid_short }}</span>
            </div>
            @php($address = \WindingDuke77\DutcTheme\SlateStats::address($server))
            <div class="slate-server-addr" title="{{ $address }} on {{ $server->node->name }}">
                <span>{{ $address }}</span>
                on {{ $server->node->name }}
            </div>
        </div>
    </div>

    <div class="slate-server-stats">
        <p><x-filament::icon icon="tabler-gauge" class="slate-ico" /><span>--</span></p>
        <p><x-filament::icon icon="tabler-device-sd-card" class="slate-ico" /><span>--</span></p>
        <p><x-filament::icon icon="tabler-database" class="slate-ico" /><span>--</span></p>
    </div>
</div>
