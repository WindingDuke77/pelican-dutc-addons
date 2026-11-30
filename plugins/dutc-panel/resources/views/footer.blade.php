<div class="whitelabel-footer">
    @if (filled($url))
        <a class="font-semibold" href="{{ $url }}" target="_blank" rel="noopener">{{ $text }}</a>
    @else
        <span class="font-semibold">{{ $text }}</span>
    @endif
    @if ($poweredBy)
        <span> - Powered by <a href="https://pelican.dev" target="_blank" rel="noopener">Pelican</a></span>
    @endif
</div>
