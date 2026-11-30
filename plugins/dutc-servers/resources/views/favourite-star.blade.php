<button type="button"
        wire:click="toggle"
        x-on:click.stop
        @class(['dutc-star', 'dutc-star-on' => $favourite])
        aria-pressed="{{ $favourite ? 'true' : 'false' }}"
        aria-label="Favourite server"
        title="{{ $favourite ? 'Remove from favourites' : 'Add to favourites' }}">
    <x-filament::icon :icon="$favourite ? 'tabler-star-filled' : 'tabler-star'" class="dutc-star-icon" />
</button>
