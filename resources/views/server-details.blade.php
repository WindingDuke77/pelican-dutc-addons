<x-filament-panels::page>
    <div wire:poll.15s class="dutc-details">
        <x-filament::section heading="Server Name" description="The name shown in the panel. It does not change the game's own server name.">
            <div class="dutc-details-name">
                <span>{{ $server->name }}</span>
                {{ $this->renameAction }}
            </div>
        </x-filament::section>

        @if ($crashSwitch)
            <x-filament::section heading="Crash alerts" description="A notification and an email when this server stops without anybody stopping it.">
                <label class="dutc-details-switch">
                    <x-filament::input.checkbox wire:model.live="crashAlerts" />
                    <span>Tell me when this server stops on its own</span>
                </label>
            </x-filament::section>
        @endif

        @if ($idleSwitch)
            <x-filament::section heading="Idle shutdown" description="Asks the server once a minute how many players are on, and stops it when nobody has been on for this long.">
                <form wire:submit="saveIdle" class="dutc-details-idle">
                    <label class="dutc-details-switch">
                        <x-filament::input.checkbox wire:model="idleOn" />
                        <span>Stop when empty for</span>
                    </label>
                    <x-filament::input.wrapper class="dutc-details-minutes" suffix="minutes">
                        <x-filament::input type="number" min="10" max="240" step="1" wire:model="idleMinutes" aria-label="Minutes" />
                    </x-filament::input.wrapper>
                    <x-filament::button type="submit" size="sm">Save</x-filament::button>
                </form>
                @error('idleMinutes') <p class="dutc-details-error">{{ $message }}</p> @enderror
            </x-filament::section>
        @endif

        @if ($notesShown)
            <x-filament::section heading="Notes" description="{{ $notesEditable ? 'Plain text, up to 5000 characters. Subusers can read them.' : 'Written by the owner or an admin.' }}">
                @if ($notesEditable)
                    <form wire:submit="saveNotes" class="dutc-details-notes-form">
                        <x-filament::input.wrapper>
                            <textarea wire:model="notes" maxlength="5000" rows="5" aria-label="Notes" class="dutc-details-notes-box"></textarea>
                        </x-filament::input.wrapper>
                        @error('notes') <p class="dutc-details-error">{{ $message }}</p> @enderror
                        <div class="dutc-details-notes-bar">
                            <x-filament::button type="submit" size="sm">Save</x-filament::button>
                        </div>
                    </form>
                @elseif (filled($notes))
                    <p class="dutc-details-notes">{{ $notes }}</p>
                @else
                    <p class="dutc-details-notes-meta">No notes yet.</p>
                @endif
                @if ($notesChanged?->updated_at)
                    <p class="dutc-details-notes-meta">Last changed by {{ $notesChanged->username ?? 'a deleted user' }}, {{ \Illuminate\Support\Carbon::parse($notesChanged->updated_at)->diffForHumans() }}</p>
                @endif
            </x-filament::section>
        @endif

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
