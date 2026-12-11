"use strict";

$(function () {
    const $page = $("#module-dashboard");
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
        orange: "#f2774b",
    };
    const fontFamily = getComputedStyle(document.body).fontFamily;
    const currency = page.dataset.currency || "";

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
        return charts[key].render();
    }

    // The donut's hole, as a share of the ring: the users chart's `donut.size`.
    const DONUT_HOLE = 0.76;

    // A long total shrinks until it fits the hole, rather than running across the ring.
    function fitTotal(total, hole) {
        total.style.fontSize = "";
        let size = parseFloat(getComputedStyle(total).fontSize);
        while (total.getBoundingClientRect().width > hole - 16 && size > 11) {
            size -= 1;
            total.style.fontSize = size + "px";
        }
    }

    function renderSales(element) {
        const series = readJson(element, "series");
        const isBar = element.dataset.type === "bar";
        replaceChart("sales", element, {
            chart: {type: isBar ? "bar" : "area", height: 330, fontFamily: fontFamily, toolbar: {show: false}, zoom: {enabled: false}},
            plotOptions: {bar: {columnWidth: "46%", borderRadius: 4}},
            series: series.map(function (item) {
                return {name: item.name, data: item.data};
            }),
            colors: series.map(function (item) {
                return tones[item.tone] || primary;
            }),
            dataLabels: {enabled: false},
            stroke: isBar ? {show: true, width: 2, colors: ["transparent"]} : {curve: "smooth", width: [3, 2, 2]},
            fill: isBar ? {type: "solid", opacity: 1} : {type: "gradient", gradient: {shadeIntensity: 1, opacityFrom: 0.28, opacityTo: 0.02, stops: [0, 90, 100]}},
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

    function renderUsers(element) {
        const segments = readJson(element, "series");
        const total = segments.reduce(function (sum, item) {
            return sum + item.value;
        }, 0);
        const center = element.parentNode.querySelector(".mdb-donut__total");
        const rendered = replaceChart("users", element, {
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
            plotOptions: {pie: {expandOnClick: false, donut: {size: DONUT_HOLE * 100 + "%"}}},
        });
        const chart = charts.users;
        rendered.then(function () {
            // The ring's radius from the chart, not the drawing: the slices are still sweeping in
            // when render() resolves, so the drawn ring is smaller than it ends up.
            const radius = chart.w.globals.radialSize;
            if (center && radius) {
                fitTotal(center, radius * 2 * DONUT_HOLE);
            }
        });
    }

    function mount(scope) {
        $(scope).find('[data-mdb-chart="sales"]').each(function () {
            renderSales(this);
        });
        $(scope).find('[data-mdb-chart="users"]').each(function () {
            renderUsers(this);
        });
        // The empty ring is plain CSS; its clientWidth is the hole, the border being the track.
        $(scope).find(".mdb-donut__ring").each(function () {
            const total = $(this).siblings(".mdb-donut__center").find(".mdb-donut__total")[0];
            if (total) {
                fitTotal(total, this.clientWidth);
            }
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
        // A redraw can answer a card as its placeholder when its build is still running elsewhere.
        fillDeferred($target);
    }

    // A failed redraw used to leave the old numbers under the new selection without a word. A
    // login or permission redirect answers HTML, which as JSON is an error too.
    // The vendor dashboard and the business overview share this file without every attribute.
    const errorText = page.dataset.errorText || "Could not load this data. Please try again.";

    function failedRedraw() {
        if (window.toastr && typeof window.toastr.error === "function") {
            window.toastr.error(errorText, {CloseButton: true, ProgressBar: true});
        }
    }

    function post(url, data, onSuccess) {
        $.post({
            url: url,
            data: data,
            dataType: "json",
            headers: {"X-CSRF-TOKEN": $('meta[name="csrf-token"]').attr("content")},
            beforeSend: function () {
                $("#loading").show();
            },
            success: function (response) {
                if (!response || typeof response !== "object") {
                    failedRedraw();
                    return;
                }
                onSuccess(response);
            },
            error: failedRedraw,
            complete: function () {
                $("#loading").hide();
            },
        });
    }

    function setParam(key, value) {
        const url = new URL(window.location.href);
        url.searchParams.set(key, value);
        window.history.replaceState(null, "", url.toString());
    }

    $page.on("change", ".order_stats_update", function () {
        const type = $(this).val();
        post(page.dataset.orderUrl, {statistics_type: type}, function (response) {
            setParam("statistics_type", type);
            swap("#order_stats", response.view);
        });
    });

    $page.on("change", ".fetch_data_zone_wise", function () {
        const zoneId = $(this).val();
        post(page.dataset.zoneUrl, {zone_id: zoneId}, function (response) {
            setParam("zone_id", zoneId);
            swap("#order_stats", response.order_stats);
            swap("#user-overview-board", response.user_overview);
            swap("#sales-chart-section", response.monthly_graph);
            swap("#top-restaurants-view", response.top_restaurants);
            swap("#popular-restaurants-view", response.popular_restaurants);
            swap("#top-selling-foods-view", response.top_selling_foods);
            swap("#top-rated-foods-view", response.top_rated_foods);
            swap("#top-rated-stores-view", response.top_rated_stores);
            swap("#top-deliveryman-view", response.top_deliveryman);
            swap("#top-customer-view", response.top_customers);
        });
    });

    $page.on("change", ".user_overview_stats_update", function () {
        const type = $(this).val();
        post(page.dataset.userOverviewUrl, {user_overview: type}, function (response) {
            setParam("user_overview", type);
            swap("#user-overview-board", response.view);
        });
    });

    $page.on("change", ".commission_overview_stats_update", function () {
        const type = $(this).val();
        post(page.dataset.commissionUrl, {commission_overview: type}, function (response) {
            setParam("commission_overview", type);
            swap("#sales-chart-section", response.view);
        });
    });

    mount(page);

    // Cards whose numbers were not cached arrive as placeholders. Each one is fetched by its own
    // GET, in parallel, so a quick card is not held back by a slow one (the stats row by the
    // leaderboard). The answer is keyed like the zone switch's response. When the server answers
    // the placeholder again -- another request's build outlasted its wait -- the card is asked for
    // once more after RETRY_AFTER, then given up on. A placeholder another redraw has already
    // replaced (a period or zone change made meanwhile) is left alone.
    const RETRY_AFTER = 10000;

    function stillBuilding(html) {
        return $("<div>").html(html).find("[data-mdb-deferred]").length > 0;
    }

    function fillOne(placeholder, attempt) {
        const section = placeholder.dataset.mdbDeferred;
        const failed = function () {
            if (!document.body.contains(placeholder)) {
                return;
            }
            const $message = $('<div class="mdb-empty"><p class="mdb-empty__text"></p></div>');
            $message.find("p").text(placeholder.dataset.errorText || errorText);
            $(placeholder).replaceWith($message);
        };
        $.get({
            url: page.dataset.deferredUrl,
            data: {sections: [section]},
            dataType: "json",
            success: function (response) {
                const html = response && typeof response === "object" ? response[section] : null;
                if (typeof html !== "string") {
                    failed();
                } else if (!document.body.contains(placeholder)) {
                    return;
                } else if (!stillBuilding(html)) {
                    swap($(placeholder).parent(), html);
                } else if (attempt === 0) {
                    setTimeout(function () {
                        if (document.body.contains(placeholder)) {
                            fillOne(placeholder, 1);
                        }
                    }, RETRY_AFTER);
                } else {
                    failed();
                }
            },
            error: failed,
        });
    }

    function fillDeferred(scope) {
        if (!page.dataset.deferredUrl) {
            return;
        }
        $(scope).find("[data-mdb-deferred]").each(function () {
            fillOne(this, 0);
        });
    }

    fillDeferred(page);
});
