<x-filament-panels::page>
    <form wire:submit="check">
        {{ $this->form }}
    </form>

    @if ($this->preview)
        <x-filament::section heading="In the file">
            <dl style="display: grid; grid-template-columns: repeat(auto-fill, minmax(180px, 1fr)); gap: 12px">
                @foreach ($this->preview as $what => $count)
                    <div>
                        <dt style="font-size: 12px; opacity: .7">{{ ucfirst($what) }}</dt>
                        <dd style="font-size: 18px; font-weight: 600">{{ $count }}</dd>
                    </div>
                @endforeach
            </dl>
        </x-filament::section>
    @endif

    <x-filament::section heading="Imports">
        @forelse ($this->imports() as $import)
            <p style="font-size: 13px; margin: 4px 0">
                {{ $import->created_at->toDayDateTimeString() }}, from {{ ucfirst($import->source) }}
                by {{ $import->user?->username ?? 'someone' }}:
                {{ collect($import->counts)->map(fn ($n, $what) => "$n $what")->implode(', ') }}
            </p>
        @empty
            <p style="font-size: 13px; opacity: .7">No imports yet. Choose a source above to start one.</p>
        @endforelse
    </x-filament::section>
</x-filament-panels::page>
