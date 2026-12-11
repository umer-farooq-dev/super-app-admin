"use strict";

/*
 * Finishes the Chart.js 2 bar chart (canvas.store-center-chart) on the store-wise and
 * provider-wise report pages. Each page builds that chart from inline JSON, and JSON cannot
 * carry a formatter function, so the axis read "3656000 ৳" and the bars were hairlines. This
 * runs once every chart on the page exists and patches the formatting in place.
 *
 * Loaded through admin-views.report.partials._report-bar-chart, which passes the currency
 * symbol and its position on the script tag.
 */
(function () {
    const script = document.currentScript;
    const symbol = (script && script.dataset.symbol) || '';
    const symbolOnRight = script && script.dataset.position === 'right';

    function money(text) {
        return symbolOnRight ? text + ' ' + symbol : symbol + ' ' + text;
    }

    // 3656000 -> "3.66M": an axis label has to fit in the gutter, the tooltip carries the exact figure.
    function short(value) {
        const units = [[1e9, 'B'], [1e6, 'M'], [1e3, 'K']];
        const abs = Math.abs(value);
        for (let i = 0; i < units.length; i++) {
            if (abs >= units[i][0]) {
                return parseFloat((value / units[i][0]).toFixed(2)) + units[i][1];
            }
        }
        return String(parseFloat(Number(value).toFixed(2)));
    }

    function exact(value) {
        return Number(value).toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
    }

    function polish(chart) {
        const yAxis = chart.options.scales.yAxes[0];
        const xAxis = chart.options.scales.xAxes[0];

        // The pages set stepSize from the sum of all bars, which gave odd steps (124000, 914000)
        // and up to ten gridlines. Let Chart.js pick round steps instead.
        delete yAxis.ticks.stepSize;
        yAxis.ticks.maxTicksLimit = 5;
        yAxis.ticks.callback = function (value) {
            return money(short(value));
        };

        xAxis.categoryPercentage = 0.6;
        xAxis.barPercentage = 0.8;
        xAxis.maxBarThickness = 36;

        // The theme's HTML tooltip stamps the current year after every title, so a yearly chart
        // read "2026, 2026"; the label itself is already the period.
        chart.options.tooltips.yearStamp = false;
        chart.options.tooltips.prefix = '';
        chart.options.tooltips.postfix = '';
        chart.options.tooltips.callbacks = Object.assign({}, chart.options.tooltips.callbacks, {
            label: function (item) {
                return money(exact(item.yLabel));
            }
        });

        chart.update();
    }

    window.addEventListener('load', function () {
        if (!window.Chart || !window.Chart.instances) {
            return;
        }
        Object.keys(window.Chart.instances).forEach(function (id) {
            const chart = window.Chart.instances[id];
            if (chart.config.type === 'bar' && chart.canvas.classList.contains('store-center-chart')) {
                polish(chart);
            }
        });
    });
})();
