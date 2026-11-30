<x-filament-widgets::widget class="dutc-quick-access">
    <div class="dutc-qa">
        <div class="dutc-qa-head">
            <x-filament::icon icon="tabler-star-filled" class="dutc-qa-head-icon" />
            <span>Quick Access</span>
            @if ($items->isNotEmpty())
                <button type="button" wire:click="clear" class="dutc-qa-clear">Clear</button>
            @endif
        </div>

        @forelse ($items as $item)
            <div class="dutc-qa-item" wire:key="qa-{{ $item['id'] }}">
                <a href="{{ $item['url'] }}" class="dutc-qa-link" title="{{ $item['path'] }}">
                    <x-filament::icon :icon="$item['directory'] ? 'tabler-folder' : 'tabler-file'" class="dutc-qa-icon {{ $item['directory'] ? 'dutc-qa-folder' : '' }}" />
                    <span>{{ $item['name'] }}</span>
                </a>
                <button type="button" wire:click="remove({{ $item['id'] }})" class="dutc-qa-unstar" title="Remove from Quick Access" aria-label="Remove {{ $item['name'] }} from Quick Access">
                    <x-filament::icon icon="tabler-star-filled" />
                </button>
            </div>
        @empty
            <p class="dutc-qa-empty">Star a file or folder to keep it here.</p>
        @endforelse
    </div>
</x-filament-widgets::widget>
