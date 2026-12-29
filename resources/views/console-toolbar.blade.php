{{-- Slate theme: uptime, command history and pop-out in the console's title bar, and a resizable console.
     wire:ignore keeps Livewire from resetting what Alpine fills in. History is the console widget's own list.
     The id is a Livewire key: on a refresh the alert banner before this bar loses its trailing whitespace, and without
     a key Livewire pairs the page's nodes one off, swapping the console for a dead copy: an empty terminal. --}}
<div id="dutc-console-bar" class="slate-console-bar" wire:ignore
     x-data="{
         uptime: '',
         open: false,
         items: [],
         consoleWire() {
             const input = document.getElementById('send-command');
             const root = input ? input.closest('[wire\\:id]') : null;
             return root ? Livewire.find(root.getAttribute('wire:id')) : null;
         },
         tick() {
             const ms = window.ServerStats?.latest()?.uptime ?? 0;
             this.uptime = ms > 0 ? this.format(ms) : '';
         },
         format(ms) {
             const minutes = Math.floor(ms / 60000);
             const d = Math.floor(minutes / 1440), h = Math.floor((minutes % 1440) / 60), m = minutes % 60;
             return d ? `${d}d ${h}h` : (h ? `${h}h ${m}m` : `${m}m`);
         },
         toggleHistory() {
             this.items = (this.consoleWire()?.history ?? []).slice(0, 15);
             this.open = !this.open;
         },
         use(command) {
             this.consoleWire()?.set('input', command);
             this.open = false;
             document.getElementById('send-command')?.focus();
         },
         popout() {
             window.open(location.pathname + '?popout=1', 'slate-console', 'width=1100,height=680');
         },
         resizable() {
             const terminal = document.getElementById('terminal');
             if (!terminal || terminal.dataset.slateResizable) return;
             terminal.dataset.slateResizable = '1';
             // try: a browser that blocks storage throws on any localStorage use; the console still works.
             let saved = NaN;
             try { saved = parseInt(localStorage.getItem('slate-console-height') || '', 10); } catch (e) {}
             if (saved >= 200) { terminal.style.height = saved + 'px'; window.dispatchEvent(new Event('resize')); }
             let timer;
             new ResizeObserver(() => {
                 // Only a height the user dragged to. Without one the console's height follows the terminal's rows, and
                 // a resize event makes Pelican refit, which on scaled screens rounds a row off each time: a loop that
                 // shrinks the console a line at a time (issue 1).
                 if (!terminal.style.height) return;
                 clearTimeout(timer);
                 timer = setTimeout(() => {
                     try { if (terminal.style.height) localStorage.setItem('slate-console-height', parseInt(terminal.style.height, 10)); } catch (e) {}
                     window.dispatchEvent(new Event('resize'));
                 }, 150);
             }).observe(terminal);
         },
     }"
     x-init="tick(); setInterval(() => tick(), 1000); setTimeout(() => resizable(), 500)">
    <span class="slate-uptime" x-show="uptime" x-cloak title="Uptime">
        <x-filament::icon icon="tabler-clock" class="slate-ico" />
        <span x-text="uptime"></span>
    </span>
    <div class="slate-history">
        <button type="button" x-on:click="toggleHistory()" title="Command history" aria-label="Command history">
            <x-filament::icon icon="tabler-history" class="slate-ico" />
        </button>
        <div class="slate-history-list" x-show="open" x-cloak x-on:click.outside="open = false">
            <template x-if="!items.length"><p>No commands sent yet.</p></template>
            <template x-for="command in items">
                <button type="button" x-on:click="use(command)" x-text="command"></button>
            </template>
        </div>
    </div>
    <button type="button" class="slate-popout-btn" x-on:click="popout()" title="Open in a new window" aria-label="Open the console in a new window">
        <x-filament::icon icon="tabler-external-link" class="slate-ico" />
    </button>
</div>
