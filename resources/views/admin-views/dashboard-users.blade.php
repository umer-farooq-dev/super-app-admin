@extends('layouts.admin.app')

@section('title', \App\CentralLogics\Helpers::get_business_settings('business_name', false) ?? translate('Dashboard'))

@push('css_or_js')
    <meta name="csrf-token" content="{{ csrf_token() }}">
@endpush

@section('content')
    @php($ride_share = (bool) addon_published_status('RideShare'))
    @php($zone_filter = $params['zone_id'] ?? null)
    @php($avatar_placeholder = asset('public/assets/admin/img/160x160/img2.jpg'))
    @php($total_customers = $blocked_customers + $active_customers)
    @php($total_deliveryman = $inactive_deliveryman + $active_deliveryman + $blocked_deliveryman)
    @php($total_riders = $rider_data['total_riders'] ?? 0)
    @php($user_kpis = array_values(array_filter([
        ['label' => translate('Total customer'), 'icon' => 'tio-user-big-outlined', 'tone' => 'teal', 'total' => $total_customers, 'url' => route('admin.users.customer.list', ['zone_id' => $zone_filter]), 'images' => collect($customers)->pluck('image_full_url')],
        ['label' => translate('Total deliveryman'), 'icon' => 'tio-bike', 'tone' => 'blue', 'total' => $total_deliveryman, 'url' => route('admin.users.delivery-man.list', ['zone_id' => $zone_filter]), 'images' => collect($delivery_man)->pluck('image_full_url')],
        $ride_share ? ['label' => translate('Total rider'), 'icon' => 'tio-car', 'tone' => 'amber', 'total' => $total_riders, 'url' => route('admin.users.rider.list', ['zone_id' => $zone_filter]), 'images' => collect($rider_data['rider_images'] ?? [])->pluck('image_full_url')] : null,
        ['label' => translate('Total employee'), 'icon' => 'tio-briefcase-outlined', 'tone' => 'violet', 'total' => $employees->count(), 'url' => route('admin.users.employee.list', ['zone_id' => $zone_filter]), 'images' => $employees->pluck('image_full_url')],
    ])))
    @php($customer_tiles = [
        ['label' => translate('Active customer'), 'icon' => 'tio-user-switch', 'tone' => 'green', 'count' => $active_customers, 'url' => route('admin.users.customer.list', ['zone_id' => $zone_filter, 'filter' => 'active'])],
        ['label' => translate('Newly joined'), 'icon' => 'tio-user-add', 'tone' => 'blue', 'count' => $newly_joined, 'url' => route('admin.users.customer.list', ['zone_id' => $zone_filter, 'filter' => 'new'])],
        ['label' => translate('Blocked customer'), 'icon' => 'tio-blocked', 'tone' => 'red', 'count' => $blocked_customers, 'url' => route('admin.users.customer.list', ['zone_id' => $zone_filter, 'filter' => 'blocked'])],
    ])
    @php($growth_series = [[
        'name' => translate('New customer growth'),
        'tone' => 'teal',
        'data' => array_map(fn ($month) => ($month === 1 ? $last_year_users : $user_data[$month - 1]) > 0 ? round($user_data[$month] / ($month === 1 ? $last_year_users : $user_data[$month - 1]), 2) : 0, range(1, 12)),
    ]])
    @php($growth_labels = array_map(fn ($month) => now()->startOfYear()->month($month)->translatedFormat('M'), range(1, 12)))
    @php($review_segments = [
        ['name' => translate('Positive'), 'tone' => 'green', 'value' => (int) $positive_reviews, 'scale' => '4-5'],
        ['name' => translate('Good'), 'tone' => 'amber', 'value' => (int) $good_reviews, 'scale' => '3'],
        ['name' => translate('Neutral'), 'tone' => 'blue', 'value' => (int) $neutral_reviews, 'scale' => '2'],
        ['name' => translate('Negative'), 'tone' => 'red', 'value' => (int) $negative_reviews, 'scale' => '1'],
    ])
    @php($deliveryman_tiles = [
        ['label' => translate('Active deliveryman'), 'icon' => 'tio-user-switch', 'tone' => 'green', 'count' => $active_deliveryman, 'url' => route('admin.users.delivery-man.list', ['zone_id' => $zone_filter, 'filter' => 'active'])],
        ['label' => translate('Newly joined deliveryman'), 'icon' => 'tio-user-add', 'tone' => 'blue', 'count' => $newly_joined_deliveryman, 'url' => route('admin.users.delivery-man.list', ['zone_id' => $zone_filter, 'filter' => 'new'])],
        ['label' => translate('Inactive deliveryman'), 'icon' => 'tio-user-outlined', 'tone' => 'amber', 'count' => $inactive_deliveryman, 'url' => route('admin.users.delivery-man.list', ['zone_id' => $zone_filter, 'filter' => 'inactive'])],
        ['label' => translate('Blocked deliveryman'), 'icon' => 'tio-blocked', 'tone' => 'red', 'count' => $blocked_deliveryman, 'url' => route('admin.users.delivery-man.list', ['zone_id' => $zone_filter, 'filter' => 'blocked'])],
    ])
    @php($rider_tiles = $ride_share ? [
        ['label' => translate('Active rider'), 'icon' => 'tio-user-switch', 'tone' => 'green', 'count' => $rider_data['active_rider'], 'url' => route('admin.users.rider.list', ['zone_id' => $zone_filter, 'filter' => 'active'])],
        ['label' => translate('Newly joined rider'), 'icon' => 'tio-user-add', 'tone' => 'blue', 'count' => $rider_data['newly_joined_rider'], 'url' => route('admin.users.rider.list', ['zone_id' => $zone_filter, 'filter' => 'new'])],
        ['label' => translate('Inactive rider'), 'icon' => 'tio-user-outlined', 'tone' => 'amber', 'count' => $rider_data['inactive_rider'], 'url' => route('admin.users.rider.list', ['zone_id' => $zone_filter, 'filter' => 'inactive'])],
        ['label' => translate('Blocked rider'), 'icon' => 'tio-blocked', 'tone' => 'red', 'count' => $rider_data['blocked_rider'], 'url' => route('admin.users.rider.list', ['zone_id' => $zone_filter, 'filter' => 'blocked'])],
    ] : [])

    <div class="content container-fluid mdb" id="module-dashboard">
        @if(auth('admin')->user()->role_id == 1 || \App\CentralLogics\Helpers::module_permission_check('dashboard'))
            @include('partials._page-head', [
                'title' => translate('User overview'),
                'icon' => asset('public/assets/admin/img/new-img/users.svg'),
                'count' => null,
                'actions' => 'admin-views.partials._users-dashboard-zone-select',
            ])

            <div class="mdb-grid {{ count($user_kpis) === 4 ? 'mdb-grid--quarters' : 'mdb-grid--lists' }}">
                @foreach($user_kpis as $kpi)
                    @php($shown_images = $kpi['images']->take(3))
                    <a class="mdb-kpi mdb-tone--{{ $kpi['tone'] }}" href="{{ $kpi['url'] }}">
                        <span class="mdb-kpi__top">
                            <span class="mdb-kpi__icon"><i class="{{ $kpi['icon'] }}"></i></span>
                            <span class="avatar-group avatar-group-sm avatar-circle">
                                @foreach($shown_images as $image)
                                    <span class="avatar">
                                        <img class="avatar-img onerror-image" src="{{ $image ?? $avatar_placeholder }}" data-onerror-image="{{ $avatar_placeholder }}" alt="" loading="lazy">
                                    </span>
                                @endforeach
                            </span>
                        </span>
                        <span class="mdb-kpi__label">{{ $kpi['label'] }}</span>
                        <span class="mdb-kpi__value">{{ number_format($kpi['total']) }}</span>
                    </a>
                @endforeach
            </div>

            <div class="mdb-grid mdb-grid--charts">
                <section class="mdb-card">
                    <div class="mdb-card__head">
                        <div class="mdb-card__heading">
                            <span class="mdb-card__heading-icon mdb-tone--teal"><i class="tio-user-big-outlined"></i></span>
                            <h2 class="mdb-card__title">{{ translate('Customer statistics') }}</h2>
                        </div>
                    </div>
                    <div class="mdb-card__body">
                        <div class="mdb-grid mdb-grid--lists">
                            @foreach($customer_tiles as $tile)
                                @php($share = $total_customers > 0 ? round($tile['count'] / $total_customers * 100) : 0)
                                <a class="mdb-status mdb-tone--{{ $tile['tone'] }}" href="{{ $tile['url'] }}">
                                    <span class="mdb-status__row">
                                        <span class="mdb-status__icon"><i class="{{ $tile['icon'] }}"></i></span>
                                        <span class="mdb-status__label">{{ $tile['label'] }}</span>
                                        <span class="mdb-status__count">{{ number_format($tile['count']) }}</span>
                                    </span>
                                    <span class="mdb-status__row">
                                        <span class="mdb-status__bar flex-grow-1"><span style="width: {{ min($share, 100) }}%"></span></span>
                                        <span class="mdb-status__share">{{ $share }}%</span>
                                    </span>
                                </a>
                            @endforeach
                        </div>
                        <div class="mdb-status-group__label">{{ translate('Customer growth') }} · {{ translate('This year') }} ({{ now()->year }})</div>
                        <div class="mdb-chart" id="customer-growth-chart"
                             data-labels="{{ json_encode($growth_labels) }}"
                             data-series="{{ json_encode($growth_series) }}"></div>
                    </div>
                </section>

                <section class="mdb-card">
                    <div class="mdb-card__head">
                        <div class="mdb-card__heading">
                            <span class="mdb-card__heading-icon mdb-tone--amber"><i class="tio-star-outlined"></i></span>
                            <h2 class="mdb-card__title">{{ translate('Customer satisfaction') }}</h2>
                        </div>
                    </div>
                    <div class="mdb-card__body">
                        <div class="mdb-donut">
                            <div class="mdb-chart" data-mdb-chart="users" data-series="{{ json_encode($review_segments) }}"></div>
                            <div class="mdb-donut__center">
                                <span class="mdb-donut__total">{{ number_format($reviews) }}</span>
                                <span class="mdb-donut__caption">{{ translate('Review received') }}</span>
                            </div>
                        </div>
                        <ul class="mdb-legend">
                            @foreach($review_segments as $segment)
                                <li class="mdb-legend__item mdb-tone--{{ $segment['tone'] }}" title="{{ translate('Scale') }}: {{ $segment['scale'] }}">
                                    <span class="mdb-dot"></span>
                                    <span class="mdb-legend__label">{{ $segment['name'] }}</span>
                                    <span class="mdb-legend__value">{{ number_format($segment['value']) }}</span>
                                    <span class="mdb-legend__share">{{ $reviews > 0 ? round($segment['value'] / $reviews * 100) : 0 }}%</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </section>
            </div>

            <div class="mdb-grid mdb-grid--charts">
                <section class="mdb-card">
                    <div class="mdb-card__head">
                        <div class="mdb-card__heading">
                            <span class="mdb-card__heading-icon mdb-tone--blue"><i class="tio-bike"></i></span>
                            <h2 class="mdb-card__title">{{ translate('Deliveryman statistics') }}</h2>
                        </div>
                    </div>
                    <div class="mdb-card__body">
                        <div class="mdb-statuses mdb-statuses--balanced">
                            @foreach($deliveryman_tiles as $tile)
                                @php($share = $total_deliveryman > 0 ? round($tile['count'] / $total_deliveryman * 100) : 0)
                                <a class="mdb-status mdb-tone--{{ $tile['tone'] }}" href="{{ $tile['url'] }}">
                                    <span class="mdb-status__row">
                                        <span class="mdb-status__icon"><i class="{{ $tile['icon'] }}"></i></span>
                                        <span class="mdb-status__label">{{ $tile['label'] }}</span>
                                        <span class="mdb-status__count">{{ number_format($tile['count']) }}</span>
                                    </span>
                                    <span class="mdb-status__row">
                                        <span class="mdb-status__bar flex-grow-1"><span style="width: {{ min($share, 100) }}%"></span></span>
                                        <span class="mdb-status__share">{{ $share }}%</span>
                                    </span>
                                </a>
                            @endforeach
                        </div>
                        <div class="mdb-status-group">
                            <div class="d-flex flex-wrap align-items-center gap-3 mb-3">
                                <div class="mdb-status-group__label flex-grow-1 mb-0">{{ translate('Currently active deliverymen') }}</div>
                                <form action="javascript:" id="search-form">
                                    <div class="input-group input--group">
                                        <input type="search" name="search" class="form-control" placeholder="{{ translate('Search by deliveryman') }}" aria-label="{{ translate('Search by deliveryman') }}">
                                        <button type="submit" class="btn btn--secondary" aria-label="{{ translate('Search') }}"><i class="tio-search"></i></button>
                                    </div>
                                </form>
                                <a href="{{ route('admin.users.delivery-man.list') }}" class="mdb-link">{{ translate('View all deliverymen') }} <i class="tio-arrow-forward"></i></a>
                            </div>
                            <div class="map-warper map-wrapper-2">
                                <div id="map-canvas"></div>
                            </div>
                        </div>
                    </div>
                </section>
                <section class="mdb-card" id="top-deliveryman-view">
                    @include('admin-views.partials._top-deliveryman', ['top_deliveryman' => $data['top_deliveryman']])
                </section>
            </div>

            @if($ride_share)
                <div class="mdb-grid mdb-grid--charts">
                    <section class="mdb-card">
                        <div class="mdb-card__head">
                            <div class="mdb-card__heading">
                                <span class="mdb-card__heading-icon mdb-tone--amber"><i class="tio-car"></i></span>
                                <h2 class="mdb-card__title">{{ translate('Rider statistics') }}</h2>
                            </div>
                        </div>
                        <div class="mdb-card__body">
                            <div class="mdb-statuses mdb-statuses--balanced">
                                @foreach($rider_tiles as $tile)
                                    @php($share = $total_riders > 0 ? round($tile['count'] / $total_riders * 100) : 0)
                                    <a class="mdb-status mdb-tone--{{ $tile['tone'] }}" href="{{ $tile['url'] }}">
                                        <span class="mdb-status__row">
                                            <span class="mdb-status__icon"><i class="{{ $tile['icon'] }}"></i></span>
                                            <span class="mdb-status__label">{{ $tile['label'] }}</span>
                                            <span class="mdb-status__count">{{ number_format($tile['count']) }}</span>
                                        </span>
                                        <span class="mdb-status__row">
                                            <span class="mdb-status__bar flex-grow-1"><span style="width: {{ min($share, 100) }}%"></span></span>
                                            <span class="mdb-status__share">{{ $share }}%</span>
                                        </span>
                                    </a>
                                @endforeach
                            </div>
                            <div class="mdb-status-group">
                                <div class="d-flex flex-wrap align-items-center gap-3 mb-3">
                                    <div class="mdb-status-group__label flex-grow-1 mb-0">{{ translate('Currently active riders') }}</div>
                                    <form action="javascript:" id="rider-search-form">
                                        <div class="input-group input--group">
                                            <input type="search" name="search" class="form-control" placeholder="{{ translate('Search by rider') }}" aria-label="{{ translate('Search by rider') }}">
                                            <button type="submit" class="btn btn--secondary" aria-label="{{ translate('Search') }}"><i class="tio-search"></i></button>
                                        </div>
                                    </form>
                                    <a href="{{ route('admin.users.rider.list') }}" class="mdb-link">{{ translate('View all riders') }} <i class="tio-arrow-forward"></i></a>
                                </div>
                                <div class="map-warper map-wrapper-2">
                                    <div id="rider-map-canvas"></div>
                                </div>
                            </div>
                        </div>
                    </section>
                    <section class="mdb-card" id="top-riders-view">
                        @include('admin-views.partials._top-riders', ['top_riders' => $rider_data['top_riders']])
                    </section>
                </div>
            @endif
        @else
            @include('partials._page-head', [
                'title' => translate('messages.welcome') . ', ' . auth('admin')->user()->f_name,
                'count' => null,
            ])
        @endif
    </div>
@endsection

@push('script_2')
    <script src="{{ asset('public/assets/admin/js/apex-charts/apexcharts.js') }}"></script>
    <script src="{{ asset('public/assets/admin/js/view-pages/module-dashboard.js') }}"></script>
    @include('partials._google-maps', ['callback' => 'initialize'])

    <script>
        "use strict";
        @php($default_location = \App\CentralLogics\Helpers::get_business_settings('default_location') ?: 0)
        const mapCenter = {
            lat: {{ $default_location ? $default_location['lat'] : '23.757989' }},
            lng: {{ $default_location ? $default_location['lng'] : '90.360587' }}
        };
        const activeMarkerIcon = "{{ asset('public/assets/admin/img/delivery_boy_active.png') }}";
        const inactiveMarkerIcon = "{{ asset('public/assets/admin/img/delivery_boy_map_inactive.png') }}";
        const ongoingOrdersLabel = @json(translate('Ongoing orders'));
        const ongoingTripsLabel = @json(translate('Ongoing trips'));
        const noDataLabel = @json(translate('No data found'));
        let map;
        let dmMarkers = [];
        @if($ride_share)
            let riderMap;
            let riderMarkers = [];
        @endif

        function personInfo(person, label) {
            return `
                <div style='float:left'>
                    <img style='max-height:40px;wide:auto;' src='${person.image_link}'>
                </div>
                <div style='float:right; padding: 10px;'>
                    <b>${person.name}</b><br/>
                    ${person.location}<br/>
                    ${label}: ${person.assigned_order_count}
                </div>`;
        }

        function markerIcon(src) {
            const icon = document.createElement("img");
            icon.src = src;
            icon.alt = "";
            icon.style.width = '100%';
            icon.style.height = '100%';
            icon.style.borderRadius = '50%';
            return icon;
        }

        function mapOptions() {
            return {
                zoom: 13,
                center: mapCenter,
                mapTypeId: google.maps.MapTypeId.ROADMAP,
            };
        }

        function initialize() {
            var dmbounds = new google.maps.LatLngBounds(null);
            var deliveryMan = @json($deliveryMen);
            map = GMaps.createMap("map-canvas", mapOptions());

            var infowindow = new google.maps.InfoWindow();

            map.fitBounds(dmbounds);

            deliveryMan.forEach(dm => {
                if (dm.lat) {
                    const point = new google.maps.LatLng(dm.lat, dm.lng);
                    dmbounds.extend(point);

                    const marker = GMaps.addMarker(map, {
                        position: point,
                        title: dm.image,
                        content: markerIcon(activeMarkerIcon),
                        onClick: (clicked) => clicked.openInfo(),
                    });
                    marker.openInfo = function () {
                        infowindow.setContent(personInfo(dm, ongoingOrdersLabel));
                        infowindow.open({ map: map, anchor: marker });
                    };

                    dmMarkers[dm.id] = marker;
                }
            });
            if (deliveryMan.length > 0) {
                map.fitBounds(dmbounds);
                let dmZoomListener = google.maps.event.addListener(map, 'idle', function () {
                    if (map.getZoom() > 16) map.setZoom(16);
                    google.maps.event.removeListener(dmZoomListener);
                });
            }
            @if($ride_share)
                initializeRiderMap();
            @endif
        }

        @if($ride_share)
            function initializeRiderMap() {
                var riderBounds = new google.maps.LatLngBounds(null);
                var riderData = @json($rider_data['map_riders'] ?? []);
                riderMap = GMaps.createMap("rider-map-canvas", mapOptions());

                var infowindow = new google.maps.InfoWindow();

                riderData.forEach(rider => {
                    if (rider.lat) {
                        const point = new google.maps.LatLng(rider.lat, rider.lng);
                        riderBounds.extend(point);

                        const marker = GMaps.addMarker(riderMap, {
                            position: point,
                            title: rider.image,
                            content: markerIcon(activeMarkerIcon),
                            onClick: (clicked) => clicked.openInfo(),
                        });
                        marker.openInfo = function () {
                            infowindow.setContent(personInfo(rider, ongoingTripsLabel));
                            infowindow.open({ map: riderMap, anchor: marker });
                        };

                        riderMarkers[rider.id] = marker;
                    }
                });
                if (riderData.length > 0) {
                    riderMap.fitBounds(riderBounds);
                    let riderZoomListener = google.maps.event.addListener(riderMap, 'idle', function () {
                        if (riderMap.getZoom() > 16) riderMap.setZoom(16);
                        google.maps.event.removeListener(riderZoomListener);
                    });
                }
            }
        @endif

        function highlightSearchResults(form, url, people, markers, targetMap, label) {
            var infowindow = new google.maps.InfoWindow();
            $.ajaxSetup({
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                }
            });
            $.post({
                url: url,
                data: new FormData(form),
                cache: false,
                contentType: false,
                processData: false,
                success: function (data) {
                    let itemCount = 0;
                    if (data.dm) {
                        people.forEach(item => {
                            const isActive = data.dm.some(match => match.id === item.id);
                            if (isActive) {
                                itemCount++
                            }

                            const markerToUpdate = markers[item.id];
                            if (markerToUpdate) {
                                markerToUpdate.content = markerIcon(isActive ? activeMarkerIcon : inactiveMarkerIcon);

                                if (isActive) {
                                    itemCount++
                                }

                                targetMap.panTo(markerToUpdate.position);
                                targetMap.setZoom(16);
                                let viewContent = personInfo(item, label);

                                if (isActive && itemCount == 1) {
                                    infowindow.setContent(viewContent);
                                    infowindow.open({ map: targetMap, anchor: markerToUpdate });
                                } else {
                                    markerToUpdate.openInfo = function () {
                                        infowindow.setContent(viewContent);
                                        infowindow.open({ map: targetMap, anchor: markerToUpdate });
                                    };
                                }
                            }
                        });
                    } else {
                        toastr.error(noDataLabel, {
                            CloseButton: true,
                            ProgressBar: true
                        });
                    }
                },
            });
        }

        $('#search-form').on('submit', function () {
            initialize();
            highlightSearchResults(this, '{{ route('admin.users.delivery-man.active-search') }}', @json($deliveryMen), dmMarkers, map, ongoingOrdersLabel);
        });

        @if($ride_share)
            $('#rider-search-form').on('submit', function () {
                initializeRiderMap();
                highlightSearchResults(this, '{{ route('admin.users.rider.active-search') }}', @json($rider_data['map_riders'] ?? []), riderMarkers, riderMap, ongoingTripsLabel);
            });
        @endif

        $(function () {
            const growthChart = document.getElementById("customer-growth-chart");
            if (!growthChart || typeof ApexCharts === "undefined") {
                return;
            }
            const primary = (getComputedStyle(document.documentElement).getPropertyValue("--primary-clr") || "").trim() || "#107980";
            const series = JSON.parse(growthChart.dataset.series || "[]");
            new ApexCharts(growthChart, {
                chart: {type: "area", height: 260, fontFamily: getComputedStyle(document.body).fontFamily, toolbar: {show: false}, zoom: {enabled: false}},
                series: series.map(item => ({name: item.name, data: item.data})),
                colors: [primary],
                dataLabels: {enabled: false},
                stroke: {curve: "smooth", width: 3},
                fill: {type: "gradient", gradient: {shadeIntensity: 1, opacityFrom: 0.28, opacityTo: 0.02, stops: [0, 90, 100]}},
                markers: {size: 0, hover: {size: 5}},
                grid: {borderColor: "#eef1f5", strokeDashArray: 4, padding: {left: 8, right: 8}},
                legend: {show: false},
                xaxis: {
                    categories: JSON.parse(growthChart.dataset.labels || "[]"),
                    axisBorder: {show: false},
                    axisTicks: {show: false},
                    labels: {style: {colors: "#7a879b", fontSize: "12px"}},
                },
                yaxis: {labels: {style: {colors: "#7a879b", fontSize: "12px"}}},
                tooltip: {shared: true, intersect: false},
            }).render();
        });
    </script>
@endpush
