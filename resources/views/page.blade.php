<x-filament-panels::page>
    @if ($this->polling())
        <div wire:poll.4s></div>
    @endif

    @if (count($this->tabs()))
        <x-filament::tabs>
            @foreach ($this->tabs() as $key => $label)
                <x-filament::tabs.item :active="$this->tab === $key" wire:click="$set('tab', '{{ $key }}')">{{ $label }}</x-filament::tabs.item>
            @endforeach
        </x-filament::tabs>
    @endif

    {{ $this->table }}
</x-filament-panels::page>
