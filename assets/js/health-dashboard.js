/**
 * Shared chart helpers for the Health dashboards.
 *
 * Every Health > ... dashboard draws through this file, so the marks, the
 * colours, the hover layer and the table twins stay identical across pages.
 * Adding a dashboard for another health item means calling these -- it should
 * not mean writing new Chart.js config.
 *
 * House rules baked in here (so no caller has to remember them):
 *   - bars capped at 24px, 4px rounded data-end, square at the baseline
 *   - 2px lines, >= 8px markers with a 2px surface ring
 *   - solid hairline gridlines one step off the surface; no dual axes ever
 *   - a tooltip on every mark, and a table twin for every chart
 *   - axis/label text wears text tokens, never the series colour
 *
 * Colours come from the CSS custom properties in assets/css/style.css, so the
 * palette lives in one place.
 */
window.HealthDashboard = (function () {
    'use strict';

    var BAR_MAX_THICKNESS = 24;
    var charts = {};

    function cssVar(name, fallback) {
        var value = getComputedStyle(document.documentElement).getPropertyValue(name);
        return (value || '').trim() || fallback;
    }

    var tokens = {
        surface: cssVar('--viz-surface', '#ffffff'),
        grid: cssVar('--viz-grid', '#e7e7e7'),
        axis: cssVar('--viz-axis', '#c2c2c2'),
        ink: cssVar('--viz-ink', '#191919'),
        inkMuted: cssVar('--viz-ink-muted', '#666666'),
        series1: cssVar('--viz-series-1', '#257de0'),
        sev: {
            severeUnder: cssVar('--viz-sev-severe-under', '#b3282a'),
            under: cssVar('--viz-sev-under', '#ea8182'),
            normal: cssVar('--viz-sev-normal', '#6b7280'),
            over: cssVar('--viz-sev-over', '#84b9f3'),
            obese: cssVar('--viz-sev-obese', '#1b64be')
        },
        status: {
            good: cssVar('--viz-status-good', '#0aac23'),
            warning: cssVar('--viz-status-warning', '#fbb315'),
            critical: cssVar('--viz-status-critical', '#dc3c3d'),
            neutral: cssVar('--viz-status-neutral', '#6b7280'),
            dark: cssVar('--viz-status-dark', '#383838')
        }
    };

    /**
     * Severity colour for one nutritional-status value, by how far it sits from
     * "Normal" and on which side -- the diverging scale described in style.css.
     * Anything unrecognised falls back to the neutral midpoint.
     */
    function severityColor(label) {
        var map = {
            'Severely Underweight': tokens.sev.severeUnder,
            'Severely Stunted': tokens.sev.severeUnder,
            'Severely Wasted': tokens.sev.severeUnder,
            'Underweight': tokens.sev.under,
            'Stunted': tokens.sev.under,
            'Wasted': tokens.sev.under,
            'Normal': tokens.sev.normal,
            'Tall': tokens.sev.over,
            'Overweight': tokens.sev.over,
            'Obese': tokens.sev.obese
        };
        return map[label] || tokens.sev.normal;
    }

    /** Case-status colour, matching the badge colours used on the records list. */
    function caseStatusColor(label) {
        var map = {
            'Active': tokens.series1,
            'Recovered': tokens.status.good,
            'Transferred': tokens.status.neutral,
            'Defaulted': tokens.status.warning,
            'Deceased': tokens.status.dark
        };
        return map[label] || tokens.status.neutral;
    }

    /** Near-black text on the light fills, white on the rest. */
    function inkOn(hex) {
        return ['#fbb315', '#84b9f3', '#f2a600'].indexOf((hex || '').toLowerCase()) !== -1
            ? '#0b0b0b'
            : '#ffffff';
    }

    function fmt(n) {
        return Number(n || 0).toLocaleString();
    }

    function sum(values) {
        return (values || []).reduce(function (a, b) { return a + Number(b || 0); }, 0);
    }

    /**
     * Prints the value at each bar's data-end: on the cap for columns, past the
     * tip for bars. Falls inside the bar only when the text genuinely fits with
     * padding on both sides -- it is never clipped and never overflows the
     * canvas.
     */
    var valueLabelPlugin = {
        id: 'hdValueLabels',
        // Off unless a chart asks for it: the plugin is registered globally, and
        // Chart.js hands a plugin an empty options object when a chart says
        // nothing about it -- which would otherwise label every chart.
        defaults: { enabled: false },
        afterDatasetsDraw: function (chart, args, opts) {
            if (!opts || opts.enabled !== true) {
                return;
            }
            var ctx = chart.ctx;
            var horizontal = chart.options.indexAxis === 'y';
            ctx.save();
            ctx.font = '600 11px Inter, system-ui, -apple-system, "Segoe UI", sans-serif';
            ctx.fillStyle = tokens.inkMuted;
            ctx.textBaseline = 'middle';

            chart.data.datasets.forEach(function (dataset, di) {
                var meta = chart.getDatasetMeta(di);
                if (meta.hidden) {
                    return;
                }
                meta.data.forEach(function (bar, i) {
                    var raw = dataset.data[i];
                    if (raw === null || raw === undefined || Number(raw) === 0) {
                        return;
                    }
                    var text = fmt(raw);
                    var width = ctx.measureText(text).width;
                    if (horizontal) {
                        var x = bar.x + 6;
                        // Measured against the canvas edge, not the plot area:
                        // the layout padding to the right of the plot is exactly
                        // the room these labels are meant to use, so the longest
                        // bar's label sits outside like all the others.
                        if (x + width > chart.width - 2) {
                            // Genuinely no room past the tip: set it inside instead.
                            x = bar.x - width - 6;
                            ctx.fillStyle = inkOn(dataset.backgroundColor instanceof Array
                                ? dataset.backgroundColor[i] : dataset.backgroundColor);
                        } else {
                            ctx.fillStyle = tokens.inkMuted;
                        }
                        ctx.textAlign = 'left';
                        ctx.fillText(text, x, bar.y);
                    } else {
                        ctx.textAlign = 'center';
                        ctx.fillStyle = tokens.inkMuted;
                        ctx.fillText(text, bar.x, bar.y - 9);
                    }
                });
            });
            ctx.restore();
        }
    };

    /** Prints one value at the series end and one at its peak -- selectively, never every point. */
    var lineLabelPlugin = {
        id: 'hdLineLabels',
        defaults: { enabled: false },
        afterDatasetsDraw: function (chart, args, opts) {
            if (!opts || opts.enabled !== true) {
                return;
            }
            var ctx = chart.ctx;
            var meta = chart.getDatasetMeta(0);
            var data = chart.data.datasets[0] ? chart.data.datasets[0].data : [];
            if (!meta || !meta.data.length || !sum(data)) {
                return;
            }
            var peak = data.indexOf(Math.max.apply(null, data.map(Number)));
            var last = data.length - 1;
            var marks = peak === last ? [last] : [peak, last];

            ctx.save();
            ctx.font = '600 11px Inter, system-ui, -apple-system, "Segoe UI", sans-serif';
            ctx.fillStyle = tokens.inkMuted;
            ctx.textBaseline = 'bottom';
            marks.forEach(function (i) {
                var point = meta.data[i];
                if (!point) {
                    return;
                }
                var area = chart.chartArea;
                var text = fmt(data[i]);
                var width = ctx.measureText(text).width;

                // A point at the very top of the scale has no room above it for
                // its label, and the label would land on the top axis tick --
                // so put it under the point instead.
                var above = point.y - 10 >= area.top + 12;
                ctx.textBaseline = above ? 'bottom' : 'top';
                var y = above ? point.y - 10 : point.y + 10;

                // Keep it clear of both edges rather than letting it run off.
                var x = Math.min(Math.max(point.x, area.left + width / 2 + 2), area.right - width / 2 - 2);
                ctx.textAlign = 'center';
                ctx.fillText(text, x, y);
            });
            ctx.restore();
        }
    };

    function baseOptions(extra) {
        return Object.assign({
            responsive: true,
            maintainAspectRatio: false,
            animation: { duration: 200 },
            layout: { padding: { top: 16, right: 12, bottom: 0, left: 0 } },
            plugins: {
                legend: { display: false },
                tooltip: {
                    backgroundColor: '#111827',
                    titleFont: { size: 12, weight: '600' },
                    bodyFont: { size: 12 },
                    padding: 10,
                    cornerRadius: 8,
                    displayColors: true,
                    boxWidth: 10,
                    boxHeight: 10,
                    usePointStyle: true
                }
            }
        }, extra || {});
    }

    /** One hairline-grid value axis. There is never a second value axis. */
    function valueAxis(horizontal) {
        return {
            beginAtZero: true,
            grid: {
                color: tokens.grid,
                lineWidth: 1,
                drawTicks: false,
                drawBorder: false,
                borderDash: []
            },
            border: { display: false, dash: [] },
            ticks: {
                color: tokens.inkMuted,
                font: { size: 11 },
                precision: 0,
                padding: horizontal ? 4 : 8
            }
        };
    }

    function categoryAxis(opts) {
        opts = opts || {};
        return {
            grid: { display: false, drawBorder: false, drawTicks: false },
            border: { color: tokens.axis, dash: [] },
            ticks: Object.assign({
                color: tokens.inkMuted,
                font: { size: 11 },
                autoSkip: false
            }, opts.ticks || {})
        };
    }

    function destroy(id) {
        if (charts[id]) {
            charts[id].destroy();
            delete charts[id];
        }
    }

    /**
     * Swaps a canvas for an empty-state message when there is nothing to plot,
     * and back again when there is. Returns true when the chart should be drawn.
     */
    function ensureData(canvasId, series, message) {
        var canvas = document.getElementById(canvasId);
        if (!canvas) {
            return false;
        }
        var holder = canvas.parentNode;
        var empty = holder.querySelector('.chart-empty');
        var hasData = series && series.values && sum(series.values) > 0;

        if (hasData) {
            canvas.style.display = '';
            if (empty) {
                empty.remove();
            }
            return true;
        }

        destroy(canvasId);
        canvas.style.display = 'none';
        if (!empty) {
            empty = document.createElement('div');
            empty.className = 'chart-empty';
            empty.innerHTML = '<i class="bi bi-clipboard2-x"></i><span></span>';
            holder.appendChild(empty);
        }
        empty.querySelector('span').textContent = message || 'No data for the selected filters yet.';
        return false;
    }

    /**
     * Either creates the chart or updates the one already on the canvas, so a
     * filter change re-renders in place with no flash and no layout jump.
     */
    function render(canvasId, config) {
        var canvas = document.getElementById(canvasId);
        if (!canvas) {
            return null;
        }
        if (charts[canvasId]) {
            var chart = charts[canvasId];
            chart.data.labels = config.data.labels;
            chart.data.datasets = config.data.datasets;
            chart.options = config.options;
            chart.update();
            return chart;
        }
        charts[canvasId] = new Chart(canvas.getContext('2d'), config);
        return charts[canvasId];
    }

    function barDataset(series, opts) {
        var colors = (series.labels || []).map(function (label, i) {
            return typeof opts.color === 'function' ? opts.color(label, i) : (opts.color || tokens.series1);
        });
        return {
            label: opts.seriesLabel || 'Cases',
            data: series.values || [],
            backgroundColor: colors,
            hoverBackgroundColor: colors,
            borderWidth: 0,
            borderRadius: 4,
            borderSkipped: 'start',   // rounded data-end, square at the baseline
            maxBarThickness: BAR_MAX_THICKNESS,
            categoryPercentage: 0.8,
            barPercentage: 0.9
        };
    }

    /** Vertical columns -- for an ordered category axis (age bands, severity classes). */
    function column(canvasId, series, opts) {
        opts = opts || {};
        if (!ensureData(canvasId, series, opts.emptyMessage)) {
            return null;
        }
        return render(canvasId, {
            type: 'bar',
            data: { labels: series.labels, datasets: [barDataset(series, opts)] },
            options: baseOptions({
                scales: {
                    x: categoryAxis({ ticks: { maxRotation: opts.rotate || 0, minRotation: 0, autoSkip: false } }),
                    y: valueAxis(false)
                },
                plugins: Object.assign(baseOptions().plugins, {
                    hdValueLabels: { enabled: true },
                    tooltip: Object.assign({}, baseOptions().plugins.tooltip, {
                        callbacks: {
                            label: function (ctx) {
                                return ' ' + fmt(ctx.parsed.y) + ' ' + (opts.unit || 'case(s)');
                            }
                        }
                    })
                })
            })
        });
    }

    /** Horizontal bars -- for ranked, long-labelled categories (barangays, intervention types). */
    function bar(canvasId, series, opts) {
        opts = opts || {};
        if (!ensureData(canvasId, series, opts.emptyMessage)) {
            return null;
        }
        return render(canvasId, {
            type: 'bar',
            data: { labels: series.labels, datasets: [barDataset(series, opts)] },
            options: baseOptions({
                indexAxis: 'y',
                layout: { padding: { top: 4, right: 40, bottom: 0, left: 0 } },
                scales: {
                    x: valueAxis(true),
                    y: categoryAxis({ ticks: { color: tokens.ink, font: { size: 11 } } })
                },
                plugins: Object.assign(baseOptions().plugins, {
                    hdValueLabels: { enabled: true },
                    tooltip: Object.assign({}, baseOptions().plugins.tooltip, {
                        callbacks: {
                            label: function (ctx) {
                                return ' ' + fmt(ctx.parsed.x) + ' ' + (opts.unit || 'case(s)');
                            }
                        }
                    })
                })
            })
        });
    }

    /** A single series over time, with a 10% wash under it and a crosshair tooltip. */
    function line(canvasId, series, opts) {
        opts = opts || {};
        if (!ensureData(canvasId, series, opts.emptyMessage)) {
            return null;
        }
        var color = opts.color || tokens.series1;
        return render(canvasId, {
            type: 'line',
            data: {
                labels: series.labels,
                datasets: [{
                    label: opts.seriesLabel || 'Cases',
                    data: series.values,
                    borderColor: color,
                    borderWidth: 2,
                    borderJoinStyle: 'round',
                    borderCapStyle: 'round',
                    tension: 0.25,
                    fill: true,
                    backgroundColor: hexToRgba(color, 0.1),
                    pointRadius: 4,                       // >= 8px mark
                    pointHoverRadius: 6,
                    pointBackgroundColor: color,
                    pointBorderColor: tokens.surface,
                    pointBorderWidth: 2,                  // 2px surface ring
                    pointHitRadius: 14                    // generous hit target
                }]
            },
            options: baseOptions({
                interaction: { mode: 'index', intersect: false },
                scales: {
                    x: categoryAxis({ ticks: { maxRotation: 0, autoSkip: true, maxTicksLimit: 8 } }),
                    y: valueAxis(false)
                },
                plugins: Object.assign(baseOptions().plugins, {
                    hdLineLabels: { enabled: true },
                    tooltip: Object.assign({}, baseOptions().plugins.tooltip, {
                        callbacks: {
                            label: function (ctx) {
                                return ' ' + fmt(ctx.parsed.y) + ' ' + (opts.unit || 'case(s)');
                            }
                        }
                    })
                })
            })
        });
    }

    function hexToRgba(hex, alpha) {
        var m = /^#?([a-f\d]{2})([a-f\d]{2})([a-f\d]{2})$/i.exec(hex || '');
        if (!m) {
            return hex;
        }
        return 'rgba(' + parseInt(m[1], 16) + ',' + parseInt(m[2], 16) + ',' + parseInt(m[3], 16) + ',' + alpha + ')';
    }

    /**
     * The tall segmented bar: one whole split into parts, with each part's share
     * printed inside when it fits, and a legend that names every part in block
     * order with its count. A part at zero draws nothing.
     */
    function segmented(containerId, series, opts) {
        opts = opts || {};
        var holder = document.getElementById(containerId);
        if (!holder) {
            return;
        }
        var total = sum(series.values);
        if (!total) {
            holder.innerHTML = '<div class="chart-empty"><i class="bi bi-clipboard2-x"></i><span>'
                + escapeHtml(opts.emptyMessage || 'No cases for the selected filters yet.') + '</span></div>';
            return;
        }

        var colorFor = opts.color || function () { return tokens.series1; };
        var parts = '';
        var legend = '';

        series.labels.forEach(function (label, i) {
            var value = Number(series.values[i] || 0);
            var share = Math.round(value / total * 100);
            var color = colorFor(label, i);
            if (value > 0) {
                // Only print the share inside a block wide enough to hold it.
                var text = share >= 8 ? share + '%' : '';
                parts += '<div class="seg-bar__part' + (inkOn(color) === '#0b0b0b' ? ' seg-bar__part--on-light' : '')
                    + '" style="flex: ' + value + ' 1 0; background-color: ' + color + ';"'
                    + ' title="' + escapeHtml(label + ': ' + fmt(value) + ' (' + share + '%)') + '"'
                    + ' tabindex="0" role="img"'
                    + ' aria-label="' + escapeHtml(label + ': ' + fmt(value) + ' cases, ' + share + ' percent') + '">'
                    + text + '</div>';
            }
            legend += '<span class="seg-legend__item">'
                + '<span class="seg-legend__swatch" style="background-color: ' + color + ';"></span>'
                + escapeHtml(label)
                + ' <span class="seg-legend__count">' + fmt(value) + '</span></span>';
        });

        holder.innerHTML = '<div class="seg-bar">' + parts + '</div><div class="seg-legend">' + legend + '</div>';
    }

    function escapeHtml(text) {
        return String(text === null || text === undefined ? '' : text).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    /**
     * The table twin of a chart: every value readable without colour, with a
     * share column so the proportions are available too.
     */
    function table(tableId, series, opts) {
        opts = opts || {};
        var el = document.getElementById(tableId);
        if (!el) {
            return;
        }
        var total = sum(series.values);
        var head = '<thead><tr><th scope="col">' + escapeHtml(opts.categoryHeader || 'Category')
            + '</th><th scope="col">' + escapeHtml(opts.valueHeader || 'Cases') + '</th></tr></thead>';
        var rows = '';
        (series.labels || []).forEach(function (label, i) {
            var value = Number(series.values[i] || 0);
            var share = total ? Math.round(value / total * 100) + '%' : '0%';
            rows += '<tr><th scope="row" class="fw-normal">' + escapeHtml(label) + '</th>'
                + '<td>' + fmt(value) + (opts.showShare === false ? '' : ' <span class="text-muted">(' + share + ')</span>') + '</td></tr>';
        });
        if (!rows) {
            rows = '<tr><td colspan="2" class="text-muted">No data for the selected filters yet.</td></tr>';
        }
        el.innerHTML = head + '<tbody>' + rows + '</tbody>';
    }

    /** Draws a chart and keeps its table twin in step, in one call. */
    function plot(kind, canvasId, tableId, series, opts) {
        ({ column: column, bar: bar, line: line, segmented: segmented })[kind](canvasId, series, opts);
        if (tableId) {
            table(tableId, series, opts);
        }
    }

    /** Wires each "Show table" button to the chart/table pair in its own card. */
    function initTableToggles(root) {
        (root || document).querySelectorAll('[data-chart-toggle]').forEach(function (btn) {
            if (btn.dataset.hdBound) {
                return;
            }
            btn.dataset.hdBound = '1';
            btn.addEventListener('click', function () {
                var card = btn.closest('.chart-card');
                var chart = card.querySelector('[data-chart-pane="chart"]');
                var tbl = card.querySelector('[data-chart-pane="table"]');
                var showTable = tbl.hasAttribute('hidden');
                tbl.toggleAttribute('hidden', !showTable);
                chart.toggleAttribute('hidden', showTable);
                btn.setAttribute('aria-pressed', showTable ? 'true' : 'false');
                btn.innerHTML = showTable
                    ? '<i class="bi bi-bar-chart"></i> Chart'
                    : '<i class="bi bi-table"></i> Table';
                // The canvas was hidden while it resized, so re-fit it.
                if (!showTable) {
                    Object.keys(charts).forEach(function (id) { charts[id].resize(); });
                }
            });
        });
    }

    return {
        tokens: tokens,
        severityColor: severityColor,
        caseStatusColor: caseStatusColor,
        column: column,
        bar: bar,
        line: line,
        segmented: segmented,
        table: table,
        plot: plot,
        destroy: destroy,
        initTableToggles: initTableToggles,
        escapeHtml: escapeHtml,
        fmt: fmt,
        valueLabelPlugin: valueLabelPlugin,
        lineLabelPlugin: lineLabelPlugin
    };
})();

if (window.Chart) {
    Chart.register(window.HealthDashboard.valueLabelPlugin, window.HealthDashboard.lineLabelPlugin);
    Chart.defaults.font.family = 'Inter, system-ui, -apple-system, "Segoe UI", sans-serif';
    Chart.defaults.color = window.HealthDashboard.tokens.inkMuted;
}
