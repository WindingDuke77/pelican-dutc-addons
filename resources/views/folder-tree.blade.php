<x-filament-widgets::widget class="dutc-folder-tree">
    <div class="dutc-qa">
        <div class="dutc-qa-head">
            <x-filament::icon icon="tabler-folders" class="dutc-qa-head-icon" />
            <span>Folders</span>
        </div>
        @if ($server)
            <ul class="dutc-tree">
                @include('dutc-files::folder-tree-nodes', ['nodes' => $tree, 'server' => $server])
            </ul>
        @endif
    </div>
</x-filament-widgets::widget>
