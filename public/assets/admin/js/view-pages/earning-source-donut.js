"use strict";

window.renderEarningSourceDonut = (function () {
    const primary = (getComputedStyle(document.documentElement).getPropertyValue("--primary-clr") || "").trim() || "#107980";
    const tones = {
        teal: primary,
        amber: "#e8a33d",
        blue: "#3f8ce8",
        violet: "#7c5cdb",
        green: "#1f9d6b",
        red: "#e5484d",
        orange: "#f2774b",
        slate: "#5b6b82",
    };

    function legendItem(segment, total, money) {
        const item = document.createElement("li");
        item.className = "mdb-legend__item mdb-tone--" + segment.tone;

        const parts = [
            ["mdb-dot", ""],
            ["mdb-legend__label", segment.label],
            ["mdb-legend__value", money(segment.value)],
            ["mdb-legend__share", (total > 0 ? Math.round(segment.value / total * 100) : 0) + "%"],
        ];
        parts.forEach(function (part) {
            const span = document.createElement("span");
            span.className = part[0];
            span.textContent = part[1];
            item.appendChild(span);
        });

        return item;
    }

    return function (wrapper, sources, money, compact) {
        if (!wrapper) {
            return;
        }

        const segments = sources.map(function (source) {
            return { label: source.label, tone: source.tone, value: Number(source.value) || 0 };
        });
        const total = segments.reduce(function (sum, segment) {
            return sum + segment.value;
        }, 0);

        wrapper.querySelector("[data-earning-source-empty]").hidden = total > 0;
        wrapper.querySelector("[data-earning-source-board]").hidden = total <= 0;

        if (wrapper.earningSourceChart) {
            wrapper.earningSourceChart.destroy();
            wrapper.earningSourceChart = null;
        }

        if (total <= 0) {
            return;
        }

        const totalElement = wrapper.querySelector("[data-earning-source-total]");
        totalElement.textContent = compact(total);
        totalElement.title = money(total);

        const legend = wrapper.querySelector("[data-earning-source-legend]");
        legend.innerHTML = "";
        segments.forEach(function (segment) {
            legend.appendChild(legendItem(segment, total, money));
        });

        wrapper.earningSourceChart = new ApexCharts(wrapper.querySelector("[data-earning-source-chart]"), {
            chart: { type: "donut", width: 260, height: 260 },
            series: segments.map(function (segment) { return segment.value; }),
            labels: segments.map(function (segment) { return segment.label; }),
            colors: segments.map(function (segment) { return tones[segment.tone] || primary; }),
            stroke: { width: 3, colors: ["#ffffff"] },
            dataLabels: { enabled: false },
            legend: { show: false },
            states: { hover: { filter: { type: "darken", value: 0.92 } } },
            tooltip: { y: { formatter: money } },
            plotOptions: { pie: { expandOnClick: false, donut: { size: "76%" } } },
        });
        wrapper.earningSourceChart.render();
    };
})();
