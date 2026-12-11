<div style="margin-bottom: 1.5rem">
    <x-filament::callout icon="tabler-shield-lock" :color="$days > 0 ? 'warning' : 'danger'">
        <x-slot name="heading">
            @if ($days > 0)
                Turn on two-factor sign-in within {{ $days }} {{ \Illuminate\Support\Str::plural('day', $days) }}
            @else
                Turn on two-factor sign-in to keep using the panel
            @endif
        </x-slot>
        <x-slot name="description">
            {{ $days > 0 ? 'Your account needs it. After that, you can only open your profile until it is on.' : 'Your time to turn it on has ended. You can only open your profile until it is on.' }}
            <x-filament::link :href="$url">Set it up on your profile</x-filament::link>
        </x-slot>
    </x-filament::callout>
</div>
