<x-filament-widgets::widget>
    <div class="dutc-overview">
        <div class="dutc-overview-stats">
            <x-filament::section>
                <p class="dutc-overview-label">Subusers</p>
                <p class="dutc-overview-value">{{ $total }}</p>
            </x-filament::section>
            <x-filament::section>
                <p class="dutc-overview-label">Without 2FA</p>
                <p class="dutc-overview-value">{{ $without2fa }} <span>of {{ $total }}</span></p>
            </x-filament::section>
        </div>

        <x-filament::section heading="Recent changes" class="dutc-overview-changes">
            @forelse ($changes as $change)
                <div class="dutc-overview-change">
                    <span>{{ $change->actor?->username ?? 'System' }} · {{ $change->getLabel() }}</span>
                    <time datetime="{{ $change->timestamp?->toIso8601String() }}">{{ $change->timestamp?->diffForHumans() }}</time>
                </div>
            @empty
                <p class="dutc-overview-empty">No changes to subusers yet.</p>
            @endforelse
        </x-filament::section>
    </div>
</x-filament-widgets::widget>
