<x-filament-panels::page>
    {{-- Its own styles, so the page keeps its layout without the other DUTC add-ons. --}}
    <style>
        .dutc-mods { display: grid; gap: 16px; grid-template-columns: repeat(auto-fit, minmax(min(280px, 100%), 1fr)); align-items: start; }
        .dutc-mods-name { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 16px; font-size: 14px; font-weight: 500; }
        .dutc-mods-buttons { display: flex; flex-wrap: wrap; gap: 8px; }
        .dutc-mods-note { margin-top: 8px; opacity: .7; font-size: 12px; overflow-wrap: anywhere; }
    </style>

    @if ($mods->isEmpty())
        <x-filament::section>No mods are offered for this game yet.</x-filament::section>
    @else
        @if ($mayRun && $backupOffered)
            <x-filament::section>
                <label class="dutc-mods-name" style="justify-content: flex-start; gap: 8px;">
                    <x-filament::input.checkbox wire:model="backupFirst" :disabled="$backupRefusal !== null" />
                    Make a backup first
                </label>
                <p class="dutc-mods-note">{{ $backupRefusal ?? 'Before an install or update. ' . \WindingDuke77\DutcGames\Services\BackupFirst::HINT }}</p>
            </x-filament::section>
        @endif
        <div class="dutc-mods">
            @foreach ($mods as $mod)
                <x-filament::section wire:key="mod-{{ $mod->id }}">
                    <div class="dutc-mods-name">
                        @php
                            $here = in_array((int) $mod->id, $installed, true);
                            $stale = in_array((int) $mod->id, $outdated, true);
                            $verb = $stale ? 'Update' : ($here ? 'Reinstall' : 'Install');
                        @endphp
                        <span>
                            {{ $mod->name }}
                            @if ($stale)
                                <x-filament::badge color="warning" style="display: inline-flex; margin-left: 6px;">Script updated</x-filament::badge>
                            @endif
                        </span>
                        <div class="dutc-mods-buttons">
                            @if ($mayRun)
                                <x-filament::button size="sm" :icon="$stale ? 'tabler-arrow-big-up-lines' : 'tabler-download'" :color="$here && !$stale ? 'gray' : 'primary'" wire:click="install({{ (int) $mod->id }})" wire:confirm="{{ $verb }} {{ $mod->name }}? The server must be stopped." wire:loading.attr="disabled">{{ $verb }}</x-filament::button>
                            @endif
                            @if ($mayRun && $here && filled($mod->uninstall_script))
                                <x-filament::button size="sm" icon="tabler-trash" color="danger" wire:click="uninstall({{ (int) $mod->id }})" wire:confirm="Uninstall {{ $mod->name }}? The server must be stopped." wire:loading.attr="disabled">Uninstall</x-filament::button>
                            @endif
                        </div>
                    </div>
                    @if ($mod->description)
                        <p class="dutc-mods-note">{{ $mod->description }}</p>
                    @endif
                    @if ($here)
                        <p class="dutc-mods-note">Installed</p>
                    @endif
                </x-filament::section>
            @endforeach
        </div>
    @endif
</x-filament-panels::page>
