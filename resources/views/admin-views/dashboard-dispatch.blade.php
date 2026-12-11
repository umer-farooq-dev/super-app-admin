@extends('layouts.admin.app')

@section('title', \App\CentralLogics\Helpers::get_business_settings('business_name', false) ?? translate('Dashboard'))

@push('css_or_js')
    <meta name="csrf-token" content="{{ csrf_token() }}">
@endpush

@section('content')
    @php($fleet_total = (int) $active_deliveryman + (int) $inactive_deliveryman)
    @php($share = fn ($value, $base) => $base > 0 ? round($value / $base * 100) : 0)
    @php($deliveryman_tiles = [
        ['label' => translate('Active deliveryman'), 'icon' => 'tio-user-switch', 'tone' => 'green', 'value' => (int) $active_deliveryman, 'share' => $share($active_deliveryman, $fleet_total), 'base' => translate('Of total'), 'url' => route('admin.users.delivery-man.list', ['filter' => 'active'])],
        ['label' => translate('Inactive deliveryman'), 'icon' => 'tio-user-outlined', 'tone' => 'red', 'value' => (int) $inactive_deliveryman, 'share' => $share($inactive_deliveryman, $fleet_total), 'base' => translate('Of total'), 'url' => route('admin.users.delivery-man.list', ['filter' => 'inactive'])],
        ['label' => translate('Fully booked deliveryman'), 'icon' => 'tio-hourglass-outlined', 'tone' => 'amber', 'value' => (int) $unavailable_deliveryman, 'share' => $share($unavailable_deliveryman, $active_deliveryman), 'base' => translate('Of active deliverymen')],
        ['label' => translate('Available to assign more orders'), 'icon' => 'tio-checkmark-circle-outlined', 'tone' => 'teal', 'value' => (int) $available_deliveryman, 'share' => $share($available_deliveryman, $active_deliveryman), 'base' => translate('Of active deliverymen')],
    ])
    @php($located_count = collect($deliveryMen)->filter(fn ($dm) => !empty($dm['lat']))->count())

    <div class="content container-fluid mdb" id="module-dashboard"
         data-deferred-url="{{ route('admin.dispatch.active-orders') }}">
        @include('partials._page-head', [
            'title' => translate('Dispatch overview'),
            'icon' => asset('public/assets/admin/img/new-img/dispatch.svg'),
            'count' => null,
        ])

        <section class="mdb-card mb-3">
            <div class="mdb-card__head">
                <div class="mdb-card__heading">
                    <span class="mdb-card__heading-icon mdb-tone--blue"><i class="tio-bike"></i></span>
                    <h2 class="mdb-card__title">{{ translate('Deliveryman statistics') }}</h2>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-3 fs-12">
                    <span class="text-muted">{{ translate('Total deliveryman') }}: <strong class="text-title">{{ number_format($fleet_total) }}</strong></span>
                    @if ((int) $suspend_deliveryman > 0)
                        <a class="d-inline-flex align-items-center gap-1 text-danger" href="{{ route('admin.users.delivery-man.list', ['filter' => 'blocked']) }}">
                            <i class="tio-blocked"></i> {{ translate('Suspended') }}: {{ number_format((int) $suspend_deliveryman) }}
                        </a>
                    @endif
                </div>
            </div>
            <div class="mdb-card__body">
                <div class="mdb-kpis">
                    @foreach($deliveryman_tiles as $tile)
                        <{{ isset($tile['url']) ? 'a' : 'div' }} class="mdb-kpi mdb-tone--{{ $tile['tone'] }}" @isset($tile['url']) href="{{ $tile['url'] }}" @endisset>
                            <span class="mdb-kpi__top">
                                <span class="mdb-kpi__icon"><i class="{{ $tile['icon'] }}"></i></span>
                                @isset($tile['url'])
                                    <i class="tio-arrow-forward mdb-kpi__go"></i>
                                @endisset
                            </span>
                            <span class="mdb-kpi__label">{{ $tile['label'] }}</span>
                            <span class="mdb-kpi__value">{{ number_format($tile['value']) }}</span>
                            <span class="mdb-kpi__foot">
                                <span class="mdb-delta mdb-delta--tone">{{ $tile['share'] }}%</span>
                                <span>{{ $tile['base'] }}</span>
                            </span>
                        </{{ isset($tile['url']) ? 'a' : 'div' }}>
                    @endforeach
                </div>
            </div>
        </section>

        <div class="mdb-grid mdb-grid--charts">
            <section class="mdb-card">
                <div class="mdb-card__head">
                    <div class="mdb-card__heading">
                        <span class="mdb-card__heading-icon mdb-tone--teal"><i class="tio-map-outlined"></i></span>
                        <h2 class="mdb-card__title">{{ translate('Currently active deliverymen') }}</h2>
                        <span class="badge badge-soft-dark">{{ number_format($located_count) }}</span>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-3">
                        @if ($located_count)
                            <form id="search-form">
                                <div class="input-group input--group">
                                    <input type="search" name="search" class="form-control" placeholder="{{ translate('Search by deliveryman') }}" aria-label="{{ translate('Search by deliveryman') }}">
                                    <button type="submit" class="btn btn--secondary" aria-label="{{ translate('Search') }}"><i class="tio-search"></i></button>
                                </div>
                            </form>
                        @endif
                        <a href="{{ route('admin.users.delivery-man.list') }}" class="mdb-link">{{ translate('View all deliverymen') }} <i class="tio-arrow-forward"></i></a>
                    </div>
                </div>
                <div class="mdb-card__body">
                    @if ($located_count)
                        <div class="map-warper map-wrapper-2">
                            <div id="map-canvas"></div>
                        </div>
                    @else
                        <div class="mdb-empty">
                            <span class="mdb-empty__icon"><i class="tio-map-outlined"></i></span>
                            <p class="mdb-empty__text">{{ translate('No data found') }}</p>
                        </div>
                    @endif
                </div>
            </section>

            <section class="mdb-card">
                <div class="mdb-card__head">
                    <div class="mdb-card__heading">
                        <span class="mdb-card__heading-icon mdb-tone--violet"><i class="tio-receipt-outlined"></i></span>
                        <h2 class="mdb-card__title">{{ translate('Active orders') }}</h2>
                        <i class="tio-info-outined text-muted" tabindex="0" data-toggle="tooltip" data-placement="top" title="{{ translate('This section only contains order data') }}"></i>
                    </div>
                </div>
                <div class="mdb-card__body" id="dispatch-active-orders">
                    @if (! empty($data['order_stats_pending']))
                        @include('admin-views.partials._dashboard-deferred', ['section' => 'active_orders'])
                    @else
                        @include('admin-views.partials._dispatch-active-orders', ['data' => $data])
                    @endif
                </div>
            </section>
        </div>
    </div>
@endsection

@push('script_2')
    <script src="{{ asset('public/assets/admin/js/apex-charts/apexcharts.js') }}"></script>
    <script src="{{ asset('public/assets/admin/js/view-pages/module-dashboard.js') }}"></script>
    @include('partials._google-maps', ['callback' => 'initialize'])

    <script>
        "use strict";
        @php($default_location = \App\CentralLogics\Helpers::get_business_settings('default_location'))
        const deliveryMen = @json($deliveryMen);
        const ongoingOrdersLabel = @json(translate('Ongoing orders'));
        const noMatchMessage = @json(translate('No data found'));
        const markerImages = {
            active: "{{ asset('public/assets/admin/img/delivery_boy_active.png') }}",
            inactive: "{{ asset('public/assets/admin/img/delivery_boy_map_inactive.png') }}"
        };
        let map = null;
        let infoWindow = null;
        const dmMarkers = {};

        function deliverymanInfo(dm) {
            const wrapper = document.createElement("div");
            wrapper.className = "d-flex align-items-center gap-2 p-1";

            const image = document.createElement("img");
            image.className = "w-40px aspect-1 object-cover rounded-circle";
            image.src = dm.image_link;
            image.alt = "";

            const text = document.createElement("div");
            const name = document.createElement("strong");
            name.className = "d-block";
            name.textContent = dm.name;
            const location = document.createElement("span");
            location.className = "d-block fs-12 text-muted";
            location.textContent = dm.location;
            const orders = document.createElement("span");
            orders.className = "d-block fs-12";
            orders.textContent = ongoingOrdersLabel + ": " + dm.assigned_order_count;

            text.append(name, location, orders);
            wrapper.append(image, text);
            return wrapper;
        }

        function markerIcon(src) {
            const icon = document.createElement("img");
            icon.src = src;
            icon.alt = "";
            icon.style.width = "100%";
            icon.style.height = "100%";
            icon.style.borderRadius = "50%";
            return icon;
        }

        function openInfo(dm) {
            infoWindow.setContent(deliverymanInfo(dm));
            infoWindow.open({ map: map, anchor: dmMarkers[dm.id] });
        }

        function showMarkers(matchedIds) {
            const bounds = new google.maps.LatLngBounds();
            const matched = [];

            infoWindow.close();
            deliveryMen.forEach(function (dm) {
                const marker = dmMarkers[dm.id];
                if (!marker) {
                    return;
                }
                const isMatch = !matchedIds || matchedIds.has(dm.id);
                marker.content = markerIcon(isMatch ? markerImages.active : markerImages.inactive);
                if (isMatch) {
                    bounds.extend(marker.position);
                    matched.push(dm);
                }
            });

            if (matched.length === 1) {
                map.panTo(dmMarkers[matched[0].id].position);
                map.setZoom(16);
                openInfo(matched[0]);
            } else if (matched.length > 1) {
                map.fitBounds(bounds);
            }

            return matched.length;
        }

        function initialize() {
            const canvas = document.getElementById("map-canvas");
            if (!canvas) {
                return;
            }

            map = GMaps.createMap(canvas, {
                zoom: 13,
                center: {
                    lat: {{ $default_location ? $default_location['lat'] : '23.757989' }},
                    lng: {{ $default_location ? $default_location['lng'] : '90.360587' }}
                },
                mapTypeId: google.maps.MapTypeId.ROADMAP,
            });
            infoWindow = new google.maps.InfoWindow();

            deliveryMen.forEach(function (dm) {
                if (!dm.lat) {
                    return;
                }
                dmMarkers[dm.id] = GMaps.addMarker(map, {
                    position: new google.maps.LatLng(dm.lat, dm.lng),
                    title: dm.name,
                    content: markerIcon(markerImages.active),
                    onClick: function () {
                        openInfo(dm);
                    },
                });
            });

            showMarkers(null);
        }

        $('#search-form').on('submit', function (event) {
            event.preventDefault();
            if (!map) {
                return;
            }

            $.post({
                url: '{{ route('admin.users.delivery-man.active-search') }}',
                data: new FormData(this),
                headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                cache: false,
                contentType: false,
                processData: false,
                success: function (data) {
                    const matchedIds = new Set((data.dm || []).map(function (dm) { return dm.id; }));
                    if (!showMarkers(matchedIds)) {
                        showMarkers(null);
                        toastr.error(noMatchMessage, { CloseButton: true, ProgressBar: true });
                    }
                },
            });
        });

        $('#search-form input[name="search"]').on('search', function () {
            if (this.value === '' && map) {
                showMarkers(null);
            }
        });
    </script>
@endpush
