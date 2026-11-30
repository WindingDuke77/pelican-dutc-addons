<x-filament-panels::page>
    <div class="dutc-catalog">
        <div class="dutc-catalog-filters">
            <x-filament::input.wrapper class="dutc-catalog-search">
                <x-filament::input type="search" wire:model.live.debounce.300ms="search" placeholder="Search {{ $total }} eggs" aria-label="Search eggs" />
            </x-filament::input.wrapper>
            <x-filament::input.wrapper>
                <x-filament::input.select wire:model.live="category" aria-label="Category">
                    <option value="">All categories</option>
                    @foreach ($categories as $name)
                        <option value="{{ $name }}">{{ $name }}</option>
                    @endforeach
                </x-filament::input.select>
            </x-filament::input.wrapper>
            <x-filament::button color="gray" wire:click="refreshCatalog" icon="tabler-refresh">Refresh</x-filament::button>
        </div>

        @if ($total === 0)
            <x-filament::section>The catalogue could not be loaded. Try Refresh in a minute.</x-filament::section>
        @endif

        <div class="dutc-catalog-grid">
            @foreach ($eggs as $egg)
                <x-filament::section wire:key="egg-{{ md5($egg['url']) }}" class="dutc-catalog-card">
                    <div class="dutc-catalog-head">
                        <div>
                            <p class="dutc-catalog-name">{{ $egg['name'] }}</p>
                            <p class="dutc-catalog-source">{{ $egg['category'] }} · from pelican-eggs</p>
                        </div>
                        @if ($egg['installed'])
                            <x-filament::badge color="success">Installed</x-filament::badge>
                        @else
                            <x-filament::button size="sm" wire:click="import(@js($egg['url']))" wire:loading.attr="disabled" icon="tabler-download">Import</x-filament::button>
                        @endif
                    </div>
                    <p class="dutc-catalog-text">{{ \Illuminate\Support\Str::limit($egg['description'], 220) }}</p>
                </x-filament::section>
            @endforeach
        </div>
    </div>
</x-filament-panels::page>
