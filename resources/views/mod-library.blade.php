<x-filament-panels::page>
    {{-- Its own styles, so the page keeps its layout without the other DUTC add-ons. --}}
    <style>
        .dutc-mods { display: grid; gap: 16px; grid-template-columns: repeat(auto-fit, minmax(min(280px, 100%), 1fr)); align-items: start; }
        .dutc-mods-name { display: flex; align-items: center; justify-content: space-between; gap: 16px; font-size: 14px; font-weight: 500; }
        .dutc-mods-buttons { display: flex; flex-shrink: 0; gap: 8px; }
        .dutc-mods-note { margin-top: 8px; opacity: .7; font-size: 12px; overflow-wrap: anywhere; }
    </style>

    @if ($mods->isEmpty())
        <x-filament::section>No mods are offered for this game yet.</x-filament::section>
    @else
        <div class="dutc-mods">
            @foreach ($mods as $mod)
                <x-filament::section wire:key="mod-{{ $mod->id }}">
                    <div class="dutc-mods-name">
                        <span>{{ $mod->name }}</span>
                        @php $here = in_array((int) $mod->id, $installed, true); @endphp
                        <div class="dutc-mods-buttons">
                            @if ($canInstall[$mod->id] ?? false)
                                <x-filament::button size="sm" icon="tabler-download" :color="$here ? 'gray' : 'primary'" wire:click="install({{ (int) $mod->id }})" wire:loading.attr="disabled">{{ $here ? 'Reinstall' : 'Install' }}</x-filament::button>
                            @endif
                            @if ($here && ($canUninstall[$mod->id] ?? false))
                                <x-filament::button size="sm" icon="tabler-trash" color="danger" wire:click="uninstall({{ (int) $mod->id }})" wire:confirm="Uninstall {{ $mod->name }} from this server?" wire:loading.attr="disabled">Uninstall</x-filament::button>
                            @endif
                        </div>
                    </div>
                    @if ($mod->description)
                        <p class="dutc-mods-note">{{ $mod->description }}</p>
                    @endif
                    <p class="dutc-mods-note">{{ $here ? 'Installed. Saved' : 'Saves' }} to {{ $mod->folder }}/{{ $mod->file_name }}</p>
                </x-filament::section>
            @endforeach
        </div>
    @endif
</x-filament-panels::page>
