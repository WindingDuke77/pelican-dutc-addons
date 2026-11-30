@foreach ($nodes as $node)
    <li wire:key="tree-{{ md5($node['path']) }}">
        <div class="dutc-tree-row">
            <button type="button" wire:click="toggle(@js($node['path']))" class="dutc-tree-toggle" aria-expanded="{{ $node['open'] ? 'true' : 'false' }}" aria-label="{{ $node['open'] ? 'Close' : 'Open' }} {{ $node['name'] }}">
                <x-filament::icon :icon="$node['open'] ? 'tabler-chevron-down' : 'tabler-chevron-right'" />
            </button>
            <a href="{{ $this->urlFor($node['path'], $server) }}" class="dutc-tree-link" title="/{{ $node['path'] }}">
                <x-filament::icon icon="tabler-folder" class="dutc-qa-icon dutc-qa-folder" />
                <span>{{ $node['name'] }}</span>
            </a>
        </div>
        @if ($node['open'] && $node['children'])
            <ul class="dutc-tree">
                @include('dutc-files::folder-tree-nodes', ['nodes' => $node['children'], 'server' => $server])
            </ul>
        @endif
    </li>
@endforeach
