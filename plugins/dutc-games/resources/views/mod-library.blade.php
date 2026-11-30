<x-filament-panels::page>
    @if ($mods->isEmpty())
        <x-filament::section>No mods are offered for this game yet.</x-filament::section>
    @else
        <div class="dutc-details-columns">
            @foreach ($mods as $mod)
                <x-filament::section wire:key="mod-{{ $mod->id }}">
                    <div class="dutc-details-name">
                        <span>{{ $mod->name }}</span>
                        @if ($canInstall)
                            <x-filament::button size="sm" icon="tabler-download" wire:click="install({{ (int) $mod->id }})" wire:loading.attr="disabled">Install</x-filament::button>
                        @endif
                    </div>
                    @if ($mod->description)
                        <p class="dutc-overview-empty" style="margin-top: 8px">{{ $mod->description }}</p>
                    @endif
                    <p class="dutc-overview-empty" style="margin-top: 8px">Saves to {{ $mod->folder }}/{{ $mod->file_name }}</p>
                </x-filament::section>
            @endforeach
        </div>
    @endif
</x-filament-panels::page>
