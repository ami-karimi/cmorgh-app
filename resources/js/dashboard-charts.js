// Renders every dashboard chart from the payload embedded on [data-dash-charts].
// A single controller avoids the previous inline-Alpine duplication and makes
// sure a Livewire re-render always destroys the old Chart.js instance first
// (otherwise the canvas is "already in use").

const instances = new WeakMap();

const numberFormat = new Intl.NumberFormat('fa-IR');
const compactFormat = new Intl.NumberFormat('fa-IR', { notation: 'compact', maximumFractionDigits: 1 });

function tooltipValue(value, unit) {
    if (unit === 'currency') return numberFormat.format(value) + ' تومان';
    return numberFormat.format(value) + ' مورد';
}

function axisValue(value, unit) {
    if (value === 0 || value === null || value === undefined) return '۰';
    return unit === 'currency' ? compactFormat.format(value) : numberFormat.format(value);
}

function withAlpha(hex, alpha) {
    const value = hex.replace('#', '');
    const r = parseInt(value.substring(0, 2), 16);
    const g = parseInt(value.substring(2, 4), 16);
    const b = parseInt(value.substring(4, 6), 16);
    return 'rgba(' + r + ',' + g + ',' + b + ',' + alpha + ')';
}

function gradient(context, color) {
    const chartArea = context.chart.chartArea;
    if (!chartArea) return withAlpha(color, 0.16);
    const fill = context.chart.ctx.createLinearGradient(0, chartArea.top, 0, chartArea.bottom);
    fill.addColorStop(0, withAlpha(color, 0.3));
    fill.addColorStop(1, withAlpha(color, 0));
    return fill;
}

function baseOptions(config) {
    return {
        responsive: true,
        maintainAspectRatio: false,
        interaction: { intersect: false, mode: 'index' },
        plugins: {
            legend: { display: false },
            tooltip: {
                rtl: true,
                textDirection: 'rtl',
                backgroundColor: '#0b1524',
                borderColor: '#2b3b52',
                borderWidth: 1,
                titleColor: '#e2e8f0',
                bodyColor: '#cbd5e1',
                padding: 10,
                cornerRadius: 8,
                displayColors: true,
                callbacks: {
                    label: (item) => {
                        const label = item.dataset.label ? item.dataset.label + ': ' : '';
                        return label + tooltipValue(item.parsed.y ?? item.parsed, config.unit);
                    },
                },
            },
        },
        scales: {
            x: {
                grid: { display: false },
                border: { display: false },
                ticks: { color: '#7f92ab', font: { family: 'IRANSans', size: 9 }, maxRotation: 0, minRotation: 0, autoSkip: true, maxTicksLimit: 6, autoSkipPadding: 10 },
            },
            y: {
                beginAtZero: true,
                border: { display: false },
                grid: { color: '#1e2a3c' },
                ticks: {
                    color: '#7f92ab',
                    font: { family: 'IRANSans', size: 9 },
                    precision: 0,
                    callback: (value) => axisValue(value, config.unit),
                },
            },
        },
    };
}

function lineConfig(config) {
    return {
        type: 'line',
        data: {
            labels: config.labels,
            datasets: config.datasets.map((dataset) => ({
                label: dataset.label,
                data: dataset.data,
                borderColor: dataset.color,
                backgroundColor: dataset.fill ? (context) => gradient(context, dataset.color) : withAlpha(dataset.color, 0.12),
                borderWidth: 2,
                pointRadius: 0,
                pointHoverRadius: 4,
                pointHoverBackgroundColor: dataset.color,
                tension: 0.28,
                cubicInterpolationMode: 'monotone',
                fill: Boolean(dataset.fill),
            })),
        },
        options: baseOptions(config),
    };
}

function barConfig(config) {
    return {
        type: 'bar',
        data: {
            labels: config.labels,
            datasets: config.datasets.map((dataset) => ({
                label: dataset.label,
                data: dataset.data,
                backgroundColor: withAlpha(dataset.color, 0.55),
                hoverBackgroundColor: dataset.color,
                borderRadius: 5,
                maxBarThickness: 24,
            })),
        },
        options: baseOptions(config),
    };
}

function doughnutConfig(config) {
    return {
        type: 'doughnut',
        data: {
            labels: config.labels,
            datasets: [{
                data: config.data,
                backgroundColor: config.colors,
                borderColor: '#0f1a2b',
                borderWidth: 2,
                hoverOffset: 5,
            }],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '64%',
            plugins: {
                legend: { display: false },
                tooltip: {
                    rtl: true,
                    textDirection: 'rtl',
                    backgroundColor: '#0b1524',
                    borderColor: '#2b3b52',
                    borderWidth: 1,
                    titleColor: '#e2e8f0',
                    bodyColor: '#cbd5e1',
                    padding: 10,
                    cornerRadius: 8,
                    callbacks: {
                        label: (item) => item.label + ': ' + numberFormat.format(item.parsed),
                    },
                },
            },
        },
    };
}

function buildConfig(config) {
    if (!config) return null;
    if (config.type === 'doughnut') return doughnutConfig(config);
    if (config.type === 'bar') return barConfig(config);
    return lineConfig(config);
}

export function renderDashboardCharts() {
    if (typeof window.Chart === 'undefined') return;

    document.querySelectorAll('[data-dash-charts]').forEach((root) => {
        let payload = {};

        try {
            payload = JSON.parse(root.dataset.dashCharts || '{}');
        } catch (error) {
            return;
        }

        root.querySelectorAll('canvas[data-dash-chart]').forEach((canvas) => {
            const key = canvas.dataset.dashChart;
            const config = buildConfig(payload[key]);

            if (!config) return;

            instances.get(canvas)?.destroy();
            instances.set(canvas, new window.Chart(canvas.getContext('2d'), config));
        });
    });
}

let scheduled = false;

function scheduleRender() {
    if (scheduled) return;
    scheduled = true;
    window.requestAnimationFrame(() => {
        scheduled = false;
        renderDashboardCharts();
    });
}

document.addEventListener('DOMContentLoaded', scheduleRender);
document.addEventListener('livewire:navigated', scheduleRender);
document.addEventListener('dashboard-refreshed', scheduleRender);
window.addEventListener('resize', () => {
    // Chart.js handles resizing itself; only the RTL layout shift needs a nudge.
    scheduleRender();
});

document.addEventListener('livewire:init', () => {
    window.Livewire.hook('commit', ({ succeed }) => {
        succeed(() => scheduleRender());
    });
});
