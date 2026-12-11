<x-filament-widgets::widget>
    <div class="dutc-console-buttons">
        @foreach ($buttons as $button)
            {{ ($this->runAction)(['button' => $button->id]) }}
        @endforeach
        {{ $this->manageAction }}
    </div>

    <x-filament-actions::modals />
</x-filament-widgets::widget>
