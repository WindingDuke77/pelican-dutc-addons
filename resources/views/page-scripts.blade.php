{{-- Slate theme: the console graphs' look, and links in notifications. In the head, so the graph plugin is in place
     before Filament loads its charts (it registers window.filamentChartJsGlobalPlugins when its chart code first runs). --}}
<script>
    (() => {
        // Console graphs: a clean line with no dots, a few quiet grid lines and small labels, and the values of every
        // series under the pointer. Only line charts on the console page; Pelican's data and colours are untouched.
        const muted = '#8b93a1';
        const grid = 'rgba(139, 147, 161, 0.12)';
        const slateGraphs = {
            id: 'slateConsoleGraphs',
            beforeUpdate(chart) {
                if (chart.config.type !== 'line' || !chart.canvas?.closest('.fi-console-page')) {
                    return;
                }

                // Chart.js options are live proxies: set each value, never copy them with {...spread} (that throws).
                const options = chart.options;
                const set = (target, values) => target && Object.entries(values).forEach(([key, value]) => { target[key] = value; });
                options.animation = false;
                set(options.interaction, { mode: 'index', intersect: false });
                set(options.elements?.point, { radius: 0, hoverRadius: 4, hitRadius: 12 });
                set(options.elements?.line, { borderWidth: 2 });
                // The series carry their own dot size, which wins over the element default above.
                chart.data.datasets.forEach((dataset) => set(dataset, { pointRadius: 0, pointHoverRadius: 4, pointHitRadius: 12 }));

                const y = options.scales?.y;
                set(y?.grid, { color: grid, drawTicks: false });
                set(y?.border, { display: false });
                set(y?.ticks, { color: muted, maxTicksLimit: 4, padding: 8, font: { size: 11 } });
                // Pelican rounds small byte values, so 0 and 0.5 both read "0 Bytes": show a repeated label once.
                set(y, {
                    afterTickToLabelConversion: (scale) => {
                        let last = null;
                        scale.ticks.forEach((tick) => {
                            tick.label === last ? (tick.label = '') : (last = tick.label);
                        });
                    },
                });
                set(options.plugins?.legend?.labels, { color: muted, usePointStyle: true, pointStyle: 'circle', boxWidth: 6, boxHeight: 6, font: { size: 11 } });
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
