<x-mail::message>
@if (filled($header))
{!! $header !!}

@endif
{!! $before !!}

@if ($button)
<x-mail::button :url="$url">
{{ $action }}
</x-mail::button>
@endif

{!! $after !!}

@if (filled($footer))
{!! $footer !!}
@endif
</x-mail::message>
