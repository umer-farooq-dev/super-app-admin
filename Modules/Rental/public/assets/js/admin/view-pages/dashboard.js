"use strict";

$(function () {
    const $page = $("#rental-dashboard");
    if (!$page.length) {
        return;
    }

    const page = $page[0];
    const charts = {};
    const rootStyle = getComputedStyle(document.documentElement);
    const primary = (rootStyle.getPropertyValue("--primary-clr") || "").trim() || "#107980";
    const tones = {
        teal: primary,
        amber: "#e8a33d",
        blue: "#3f8ce8",
        violet: "#7c5cdb",
        green: "#1f9d6b",
        red: "#e5484d",
    };
    const fontFamily = getComputedStyle(document.body).fontFamily;
    const currency = (page.dataset.currency || "").trim();

    function readJson(element, key) {
        try {
            return JSON.parse(element.dataset[key] || "[]");
        } catch (error) {
            return [];
        }
    }

    function compact(value) {
        const abs = Math.abs(value);
        if (abs >= 1e9) return (value / 1e9).toFixed(1).replace(/\.0$/, "") + "B";
        if (abs >= 1e6) return (value / 1e6).toFixed(1).replace(/\.0$/, "") + "M";
        if (abs >= 1e3) return (value / 1e3).toFixed(1).replace(/\.0$/, "") + "K";
        return String(Math.round(value));
    }

    function money(value) {
        return currency + Number(value || 0).toLocaleString(undefined, {maximumFractionDigits: 2});
    }

    function replaceChart(key, element, options) {
        if (charts[key]) {
            try {
                charts[key].destroy();
            } catch (error) {
            }
        }
        charts[key] = new ApexCharts(element, options);
        charts[key].render();
    }

    function renderSales(element) {
        const series = readJson(element, "series");
        replaceChart("sales", element, {
            chart: {type: "area", height: 330, fontFamily: fontFamily, toolbar: {show: false}, zoom: {enabled: false}},
            series: series.map(function (item) {
                return {name: item.name, data: item.data};
            }),
            colors: series.map(function (item) {
                return tones[item.tone] || primary;
            }),
            dataLabels: {enabled: false},
            stroke: {curve: "smooth", width: 3},
            fill: {type: "gradient", gradient: {shadeIntensity: 1, opacityFrom: 0.28, opacityTo: 0.02, stops: [0, 90, 100]}},
            markers: {size: 0, hover: {size: 5}},
            grid: {borderColor: "#eef1f5", strokeDashArray: 4, padding: {left: 8, right: 8}},
            legend: {show: false},
            xaxis: {
                categories: readJson(element, "labels"),
                axisBorder: {show: false},
                axisTicks: {show: false},
                labels: {style: {colors: "#7a879b", fontSize: "12px"}},
                crosshairs: {stroke: {color: "#c9d1dc", dashArray: 3}},
            },
            yaxis: {labels: {style: {colors: "#7a879b", fontSize: "12px"}, formatter: compact}},
            tooltip: {shared: true, intersect: false, y: {formatter: money}},
        });
    }

    function renderDonut(element) {
        const segments = readJson(element, "series");
        const total = segments.reduce(function (sum, item) {
            return sum + item.value;
        }, 0);
        replaceChart("donut", element, {
            chart: {type: "donut", width: 260, height: 260, fontFamily: fontFamily},
            series: total > 0 ? segments.map(function (item) {
                return item.value;
            }) : [1],
            labels: total > 0 ? segments.map(function (item) {
                return item.name;
            }) : [""],
            colors: total > 0 ? segments.map(function (item) {
                return tones[item.tone] || primary;
            }) : ["#eef1f5"],
            stroke: {width: 3, colors: ["#ffffff"]},
            dataLabels: {enabled: false},
            legend: {show: false},
            tooltip: {enabled: total > 0},
            states: {hover: {filter: {type: total > 0 ? "darken" : "none", value: 0.92}}},
            plotOptions: {pie: {expandOnClick: false, donut: {size: "76%"}}},
        });
    }

    function mount(scope) {
        $(scope).find('[data-rental-chart="sales"]').each(function () {
            renderSales(this);
        });
        $(scope).find('[data-rental-chart="donut"]').each(function () {
            renderDonut(this);
        });
        $(scope).find(".onerror-image").on("error", function () {
            const fallback = $(this).data("onerror-image");
            if (fallback && this.src !== fallback) {
                this.src = fallback;
            }
        });
    }

    function swap(selector, html) {
        if (typeof html !== "string") {
            return;
        }
        const $target = $(selector);
        $target.html(html);
        mount($target);
    }

    // A failed card shows its own error with a Retry (same request again); the other cards keep their data.
    function errorState(retry) {
        const $state = $('<div class="mdb-empty">').append(
            $('<span class="mdb-empty__icon"><i class="tio-error-outlined"></i></span>'),
            $('<p class="mdb-empty__text">').text(page.dataset.loadError || ""),
            $('<button type="button" class="btn btn--primary btn-sm">').text(page.dataset.retryText || "").on("click", retry)
        );
        return $state;
    }

    function showError(selector, retry) {
        const $target = $(selector);
        // Top customer / provider cards are swapped whole, so keep the error inside a card body there.
        $target.html($target.hasClass("mdb-card") ? $('<div class="mdb-card__body">').append(errorState(retry)) : errorState(retry));
    }

    function get(url, data, onSuccess, targets) {
        $.get({
            url: url,
            data: data,
            timeout: 30000,
            headers: {"X-CSRF-TOKEN": $('meta[name="csrf-token"]').attr("content")},
            beforeSend: function () {
                $("#loading").show();
            },
            success: onSuccess,
            error: function (xhr, status) {
                if (status === "abort") {
                    return;
                }
                toastr.error(page.dataset.loadError || "");
                const retry = function () {
                    get(url, data, onSuccess, targets);
                };
                (targets || []).forEach(function (selector) {
                    showError(selector, retry);
                });
            },
            complete: function () {
                $("#loading").hide();
            },
        });
    }

    function zoneId() {
        return $page.find(".fetch_data_zone_wise").val() || "all";
    }

    function insertParam(key, value) {
        const url = new URL(window.location.href);
        url.searchParams.set(key, value);
        window.history.pushState("page2", "Title", page.dataset.currentUrl + url.search);
    }

    function tripTypeFilters() {
        return {
            trip_overview: $page.find('select[name="trip_overview"]').val() || "all",
            trip_driven_by: $page.find('select[name="trip_driven_by"]').val() || "all",
        };
    }

    $page.on("change", ".fetch_data_zone_wise", function () {
        // Each card keeps its own filters when the zone changes.
        const filters = $.extend({
            zone_id: zoneId(),
            statistics_type: $page.find('input[name="statistics_type"]:checked').val() || "all",
            commission_overview: $page.find('select[name="commission_overview"]').val() || "all",
        }, tripTypeFilters());
        get(page.dataset.dashboardUrl, filters, function (data) {
            // Kept in the URL so a page refresh reloads the same zone.
            insertParam("zone_id", filters.zone_id);
            swap("#deliveryStatistics", data.delivery_statistics);
            swap("#commission-overview-board", data.sale_chart);
            swap("#topProviders", data.top_providers);
            swap("#topCustomers", data.top_customers);
            swap("#trip-overview-board", data.by_trip_type);
            $("#zoneName").text(data.zoneName);
        }, ["#deliveryStatistics", "#commission-overview-board", "#topProviders", "#topCustomers", "#trip-overview-board"]);
    });

    $page.on("change", ".trip_stats_update", function () {
        const type = $(this).val();
        get(page.dataset.dashboardUrl, {zone_id: zoneId(), statistics_type: type}, function (data) {
            insertParam("statistics_type", type);
            swap("#deliveryStatistics", data.delivery_statistics);
        }, ["#deliveryStatistics"]);
    });

    $page.on("change", ".user_overview_stats_update", function () {
        const filters = tripTypeFilters();
        get(page.dataset.tripTypeUrl, $.extend({zone_id: zoneId()}, filters), function (data) {
            insertParam("trip_overview", filters.trip_overview);
            insertParam("trip_driven_by", filters.trip_driven_by);
            swap("#trip-overview-board", data.view);
        }, ["#trip-overview-board"]);
    });

    $page.on("change", ".commission_overview_stats_update", function () {
        const type = $(this).val();
        get(page.dataset.commissionUrl, {commission_overview: type, zone_id: zoneId()}, function (data) {
            insertParam("commission_overview", type);
            swap("#commission-overview-board", data.view);
        }, ["#commission-overview-board"]);
    });

    mount(page);
});
