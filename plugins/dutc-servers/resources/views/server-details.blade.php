<x-filament-panels::page>
    <div wire:poll.15s class="dutc-details">
        <x-filament::section heading="Server Name" description="The name shown in the panel. It does not change the game's own server name.">
            <div class="dutc-details-name">
                <span>{{ $server->name }}</span>
                {{ $this->renameAction }}
            </div>
        </x-filament::section>

        <div class="dutc-details-columns">
            <x-filament::section heading="Server Limits">
                <dl class="dutc-details-list">
                    @foreach ($limits as $label => $value)
                        <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
                    @endforeach
                </dl>
            </x-filament::section>

            <x-filament::section heading="Server Info">
                <dl class="dutc-details-list">
                    @foreach ($info as $label => $value)
                        <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
                    @endforeach
                </dl>
            </x-filament::section>

            <x-filament::section heading="Usage">
                <dl class="dutc-details-list">
                    @foreach ($usage as $label => $value)
                        <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
                    @endforeach
                </dl>
            </x-filament::section>
        </div>
    </div>
</x-filament-panels::page>
