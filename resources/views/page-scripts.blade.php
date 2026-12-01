{{-- Slate theme: the console graphs' look, and links in notifications. In the head, so the graph plugin is in place
     before Filament loads its charts (it registers window.filamentChartJsGlobalPlugins when its chart code first runs). --}}
<script>
    (() => {
        // Console graphs: the theme's accent colour (a second, contrasting one for the other series of network and disk)
        // over a fill that fades out, no dots, a few quiet grid lines, units on the labels, and the values of every
        // series under the pointer. Only line charts on the console page; Pelican's data is untouched.
        const muted = '#8b93a1';
        const grid = 'rgba(139, 147, 161, 0.12)';
        const binary = @js((bool) config('panel.use_binary_prefix', true));
        const base = binary ? 1024 : 1000;
        const sizes = binary ? ['Bytes', 'KiB', 'MiB', 'GiB', 'TiB'] : ['Bytes', 'KB', 'MB', 'GB', 'TB'];

        // The accent as [r, g, b], read through a canvas so any CSS colour (oklch too) works. The second series turns
        // the hue a third of the way round (pink gives light blue, blue gives green); browsers without relative
        // colours get light blue.
        let palette = null;
        const rgb = (css) => {
            const ctx = document.createElement('canvas').getContext('2d');
            ctx.fillStyle = '#000';
            ctx.fillStyle = css;
            ctx.fillRect(0, 0, 1, 1);
            return [...ctx.getImageData(0, 0, 1, 1).data.slice(0, 3)];
        };
        const colours = (el) => {
            if (palette) return palette;
            const probe = document.createElement('i');
            el.appendChild(probe);
            probe.style.color = 'var(--w-accent, rgb(96, 165, 250))';
            const first = getComputedStyle(probe).color;
            const turned = 'oklch(from var(--w-accent, rgb(96, 165, 250)) l c calc(h - 120))';
            probe.style.color = CSS.supports('color', 'oklch(from red l c h)') ? turned : 'rgb(91, 206, 250)';
            const second = getComputedStyle(probe).color;
            probe.remove();
            return (palette = [rgb(first), rgb(second)]);
        };
        const rgba = ([r, g, b], a) => `rgba(${r}, ${g}, ${b}, ${a})`;
        const fade = (colour, alpha) => ({ chart }) => {
            const area = chart.chartArea;
            if (!area) return rgba(colour, alpha);
            const gradient = chart.ctx.createLinearGradient(0, area.top, 0, area.bottom);
            gradient.addColorStop(0, rgba(colour, alpha));
            gradient.addColorStop(1, rgba(colour, 0));
            return gradient;
        };
        const bytes = (value) => {
            const i = value < 1 ? 0 : Math.min(sizes.length - 1, Math.floor(Math.log(value) / Math.log(base)));
            return `${+(value / base ** i).toFixed(1)} ${sizes[i]}`;
        };
        // A round step for a byte axis (512 Bytes, 1 KiB, 20 KiB...) giving about three lines up to the highest value.
        const byteStep = (max) => {
            const top = Math.max(max, base);
            const unit = base ** Math.floor(Math.log(top) / Math.log(base));
            return [0.5, 1, 2, 2.5, 5, 10, 20, 25, 50, 100, 200, 250, 500].map((m) => m * unit).find((step) => step * 3 >= top) ?? unit * 1000;
        };
        const units = {
            cpu: (value) => `${+(+value).toFixed(1)}%`,
            memory: (value) => `${+(+value).toFixed(2)} ${sizes[3]}`,
            network: bytes,
            'disk-io': bytes,
        };

        const slateGraphs = {
            id: 'slateConsoleGraphs',
            beforeUpdate(chart) {
                const widget = chart.canvas?.closest('.fi-console-page [wire\\:name]');
                if (chart.config.type !== 'line' || !widget) {
                    return;
                }
                // "server-cpu-chart" or, for Pelican's own widgets on a running server, "App\...\ServerCpuChart".
                const kind = (widget.getAttribute('wire:name').match(/(cpu|memory|network|disk-?io)-?chart$/i) || [])[1]?.toLowerCase().replace('diskio', 'disk-io');
                const format = units[kind] ?? ((value) => value);
                const series = colours(widget);
                const two = chart.data.datasets.length > 1;

                // Chart.js options are live proxies: set each value, never copy them with {...spread} (that throws).
                const options = chart.options;
                const set = (target, values) => target && Object.entries(values).forEach(([key, value]) => { target[key] = value; });
                options.animation = false;
                set(options.interaction, { mode: 'index', intersect: false });
                set(options.elements?.point, { radius: 0, hoverRadius: 4, hitRadius: 12 });
                set(options.elements?.line, { borderWidth: 2 });
                // The series carry their own colours and dot size, which win over the defaults above.
                chart.data.datasets.forEach((dataset, i) => set(dataset, {
                    borderColor: rgba(series[i % 2], 1),
                    backgroundColor: fade(series[i % 2], two ? 0.18 : 0.32),
                    pointBackgroundColor: rgba(series[i % 2], 1),
                    pointBorderColor: rgba(series[i % 2], 1),
                    pointRadius: 0,
                    pointHoverRadius: 4,
                    pointHitRadius: 12,
                    borderWidth: 2,
                    tension: 0.35,
                    cubicInterpolationMode: 'monotone',
                }));

                const y = options.scales?.y;
                set(y?.grid, { color: grid, drawTicks: false });
                set(y?.border, { display: false });
                set(y?.ticks, { color: muted, maxTicksLimit: 4, padding: 8, font: { size: 11 }, callback: format });
                // Byte axes step in round sizes, and an idle disk or network reads 0 to 1 KiB rather than 0 to 1 Bytes.
                if (kind === 'network' || kind === 'disk-io') {
                    const max = Math.max(0, ...chart.data.datasets.flatMap((dataset) => dataset.data.map(Number).filter(Number.isFinite)));
                    const step = byteStep(max);
                    set(y, { suggestedMax: step * Math.max(2, Math.ceil(max / step)) });
                    set(y.ticks, { stepSize: step });
                }
                set(options.plugins?.tooltip, {
                    displayColors: two,
                    usePointStyle: true,
                    callbacks: {
                        label: (item) => (two && item.dataset.label ? `${item.dataset.label}: ` : '') + format(item.parsed.y),
                        labelColor: (item) => ({ borderColor: rgba(series[item.datasetIndex % 2], 1), backgroundColor: rgba(series[item.datasetIndex % 2], 1) }),
                    },
                });
                // Pelican rounds small byte values, so 0 and 0.5 both read "0 Bytes": show a repeated label once.
                set(y, {
                    afterTickToLabelConversion: (scale) => {
                        let last = null;
                        scale.ticks.forEach((tick) => {
                            tick.label === last ? (tick.label = '') : (last = tick.label);
                        });
                    },
                });
                // The legend dots in each series' own colour (its fill is a gradient, which a dot cannot show).
                set(options.plugins?.legend?.labels, {
                    color: muted, usePointStyle: true, pointStyle: 'circle', boxWidth: 6, boxHeight: 6, font: { size: 11 },
                    generateLabels: (c) => c.constructor.defaults.plugins.legend.labels.generateLabels(c).map((label) => Object.assign(label, {
                        fillStyle: rgba(series[label.datasetIndex % 2], 1),
                        strokeStyle: rgba(series[label.datasetIndex % 2], 1),
                    })),
                });
            },
        };
        window.filamentChartJsGlobalPlugins = [...(window.filamentChartJsGlobalPlugins || []), slateGraphs];

        // Web addresses in notifications (the link to an uploaded log, say) become links that open in a new tab. The
        // text is only ever wrapped in a link, never read as HTML, and only http and https addresses count.
        const linkify = (notification) => {
            const walker = document.createTreeWalker(notification, NodeFilter.SHOW_TEXT);
            const texts = [];
            while (walker.nextNode()) {
                texts.push(walker.currentNode);
            }

            for (const text of texts) {
                if (text.parentElement?.closest('a, button') || !/https?:\/\//.test(text.textContent)) {
                    continue;
                }

                const parts = document.createDocumentFragment();
                text.textContent.split(/(https?:\/\/[^\s<>"']+)/).forEach((part, i) => {
                    if (i % 2 === 0) {
                        part && parts.append(part);

                        return;
                    }

                    const link = document.createElement('a');
                    link.href = part;
                    link.textContent = part;
                    link.target = '_blank';
                    link.rel = 'noopener noreferrer';
                    link.className = 'slate-link';
                    parts.append(link);
                });
                text.replaceWith(parts);
            }
        };

        // Off in Admin, Plugins, DUTC Theme, Settings: notifications stay as Pelican shows them.
        if (!@js((bool) config('dutc-theme.notification_links'))) {
            return;
        }

        new MutationObserver((changes) => {
            for (const change of changes) {
                for (const node of change.addedNodes) {
                    if (node.nodeType !== 1) {
                        continue;
                    }

                    const found = node.matches('.fi-no-notification') ? [node] : node.querySelectorAll?.('.fi-no-notification') ?? [];
                    found.forEach(linkify);
                }
            }
        }).observe(document.documentElement, { childList: true, subtree: true });
    })();
</script>
