<x-filament-panels::page>
    <div wire:init="measure" class="dutc-disk">
        <div>
            <x-filament::button tag="a" :href="$this->filesUrl()" color="gray" icon="tabler-arrow-back-up">Back to files</x-filament::button>
        </div>

        @if ($failed)
            <p class="dutc-disk-summary">Could not count the files. The node did not answer. Reload the page to try again.</p>
        @elseif ($found === null)
            <p class="dutc-disk-summary">Counting... A big folder can take up to {{ \WindingDuke77\DutcFiles\Services\DiskUse::MAX_SECONDS }} seconds.</p>
        @else
            <p class="dutc-disk-summary">
                {{ convert_bytes_to_readable($found['total'], 1) }} in {{ number_format($found['count']) }} {{ str('file')->plural($found['count']) }}.
                Counted {{ \Illuminate\Support\Carbon::parse($found['at'])->diffForHumans() }}. Counts are kept for 2 minutes.
                @if ($found['unread']) {{ $found['unread'] }} {{ str('folder')->plural($found['unread']) }} could not be read. @endif
                @foreach ($found['notes'] as $note) {{ $note }} @endforeach
                @if ($found['notes'] || $found['unread']) Sizes count only what was read, so open a smaller folder to see more. @endif
            </p>

            <div class="dutc-disk-lists">
                @foreach (['folders' => 'Biggest folders', 'files' => 'Biggest files'] as $kind => $heading)
                    <div class="dutc-disk-list">
                        <div class="dutc-disk-heading">{{ $heading }}</div>
                        @forelse ($found[$kind] as $row)
                            {{-- A file opens the folder it is in: big files are rarely ones the editor can open. --}}
                            <a href="{{ $this->folderUrl($kind === 'folders' ? $row['path'] : (dirname($row['path']) ?: '/')) }}" class="dutc-disk-row">
                                <code>{{ ltrim($row['path'], '/') }}</code>
                                <span>{{ convert_bytes_to_readable($row['size'], 1) }}</span>
                            </a>
                        @empty
                            <p class="dutc-disk-row">None found.</p>
                        @endforelse
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    <style>
        .dutc-disk { display: grid; gap: 12px; }
        .dutc-disk-summary { font-size: 14px; opacity: .75; }
        .dutc-disk-lists { display: grid; gap: 12px; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); align-items: start; }
        .dutc-disk-list { border: 1px solid rgb(127 127 127 / .25); border-radius: 8px; overflow: hidden; }
        .dutc-disk-heading { padding: 8px 12px; font-weight: 600; font-size: 14px; background: rgb(127 127 127 / .08); }
        .dutc-disk-row { display: flex; gap: 12px; justify-content: space-between; padding: 4px 12px; font-size: 13px; }
        a.dutc-disk-row:hover { background: rgb(127 127 127 / .1); }
        .dutc-disk-row code { word-break: break-all; }
        .dutc-disk-row span { white-space: nowrap; opacity: .75; }
    </style>
</x-filament-panels::page>
