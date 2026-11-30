{{-- Slate theme: the old panel's console font and colours.
     Pelican's console builds its terminal from window.Xterm; this hands it a Terminal that starts
     with these settings. A console font or size picked in the user's profile is left alone. --}}
<link rel="preconnect" href="https://fonts.bunny.net">
<link rel="stylesheet" href="https://fonts.bunny.net/css?family=jetbrains-mono:400,700&display=swap">
<script>
    // The console's pop-out window shows the console alone.
    if (new URLSearchParams(location.search).has('popout')) {
        document.documentElement.classList.add('slate-popout');
    }

    (() => {
        const font = '"JetBrains Mono", "Cascadia Code", "Fira Code", Consolas, Menlo, Monaco, monospace';
        const theme = {
            background: '#060709',
            foreground: '#e7e8ec',
            cursor: 'transparent',
            selectionBackground: 'rgba(137, 186, 255, 0.3)',
            black: '#1b1e22',
            red: '#e5484d',
            green: '#46a758',
            yellow: '#ffd60a',
            blue: '#7ba9ff',
            magenta: '#bb80b3',
            cyan: '#00a2c7',
            white: '#e7e8ec',
            brightBlack: '#8b93a1',
            brightRed: '#ff6369',
            brightGreen: '#46a758',
            brightYellow: '#ffd60a',
            brightBlue: '#89baff',
            brightMagenta: '#c792ea',
            brightCyan: '#4ccce6',
            brightWhite: '#ffffff',
        };

        const wrap = (xterm) => {
            if (!xterm || xterm.slate) {
                return xterm;
            }

            class SlateTerminal extends xterm.Terminal {
                constructor(options = {}) {
                    const mine = { ...options, theme: { ...(options.theme || {}), ...theme } };

                    if (/^monospace(, monospace)?$/.test(mine.fontFamily || 'monospace')) {
                        mine.fontFamily = font;
                    }

                    if (mine.fontSize === 14) {
                        // xterm's row is the font's full glyph box times lineHeight, and lineHeight cannot go below 1,
                        // so 13px rows come out about 17px against the old panel's 16px.
                        mine.fontSize = 13;
                        mine.lineHeight = 1;
                    }

                    super(mine);

                    // The web font may arrive after the terminal measured its letters; measure again once it has.
                    if (mine.fontFamily === font && document.fonts && !document.fonts.check('13px "JetBrains Mono"')) {
                        document.fonts.load('13px "JetBrains Mono"').then(() => {
                            this.options.fontFamily = font + ' ';
                            window.dispatchEvent(new Event('resize'));
                        });
                    }
                }
            }

            return { ...xterm, Terminal: SlateTerminal, slate: true };
        };

        let current = wrap(window.Xterm);

        try {
            Object.defineProperty(window, 'Xterm', {
                configurable: true,
                get: () => current,
                set: (value) => { current = wrap(value); },
            });
        } catch (error) {
            // Leave Pelican's console as it is.
        }
    })();
</script>
