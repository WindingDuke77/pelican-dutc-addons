<x-filament-panels::page>
    <form wire:submit="search" class="dutc-search-form">
        <x-filament::input.wrapper class="dutc-search-input" :valid="! $errors->has('needle')">
            <x-filament::input type="text" wire:model="needle" placeholder="Text to find, for example max-players" autofocus />
        </x-filament::input.wrapper>
        <label class="dutc-search-regex">
            <x-filament::input.checkbox wire:model="regex" />
            <span>Regular expression</span>
        </label>
        <x-filament::button type="submit" icon="tabler-search" wire:loading.attr="disabled" wire:target="search">
            <span wire:loading.remove wire:target="search">Search</span>
            <span wire:loading wire:target="search">Searching...</span>
        </x-filament::button>
        <x-filament::button tag="a" :href="$this->filesUrl()" color="gray" icon="tabler-arrow-back-up">Back to files</x-filament::button>
    </form>
    @error('needle')<p class="dutc-search-error">{{ $message }}</p>@enderror

    @if ($found !== null)
        <p class="dutc-search-summary">
            {{ count($found['results']) }} {{ str('match')->plural(count($found['results'])) }} in {{ $found['files'] }} {{ str('file')->plural($found['files']) }} searched.
            @if ($found['skipped']) {{ $found['skipped'] }} could not be read. @endif
            @if ($found['stopped']) {{ $found['stopped'] }} Search a smaller folder to see more. @endif
        </p>

        @if ($found['results'])
            <div class="dutc-search-results">
                @foreach (collect($found['results'])->groupBy('file') as $file => $lines)
                    <div class="dutc-search-file">
                        <a href="{{ $this->editUrl($file) }}" class="dutc-search-name">{{ ltrim($file, '/') }}</a>
                        @foreach ($lines as $hit)
                            <a href="{{ $this->editUrl($file) }}" class="dutc-search-line"><span>{{ $hit['line'] }}</span><code>{{ $hit['text'] }}</code></a>
                        @endforeach
                    </div>
                @endforeach
            </div>
        @endif
    @endif

    <style>
        .dutc-search-form { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
        .dutc-search-input { flex: 1; min-width: 240px; }
        .dutc-search-regex { display: flex; gap: 6px; align-items: center; font-size: 14px; }
        .dutc-search-error { color: rgb(239 68 68); font-size: 13px; }
        .dutc-search-summary { font-size: 14px; opacity: .75; }
        .dutc-search-results { display: grid; gap: 12px; }
        .dutc-search-file { border: 1px solid rgb(127 127 127 / .25); border-radius: 8px; overflow: hidden; }
        .dutc-search-name { display: block; padding: 8px 12px; font-weight: 600; font-size: 14px; background: rgb(127 127 127 / .08); }
        .dutc-search-line { display: flex; gap: 12px; padding: 4px 12px; font-size: 13px; }
        .dutc-search-line:hover { background: rgb(127 127 127 / .1); }
        .dutc-search-line span { min-width: 3em; text-align: right; opacity: .55; }
        .dutc-search-line code { white-space: pre-wrap; word-break: break-all; }
    </style>
</x-filament-panels::page>
