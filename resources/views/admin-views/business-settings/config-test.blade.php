@extends('layouts.admin.app')

@section('title', translate('Test map APIs'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
@endpush

@section('content')
    @php
        $client_checks = [
            'js' => 'Maps JavaScript API',
            'places' => 'Places API (New)',
            'routes' => 'Routes API: computeRouteMatrix',
            'map_id' => 'Map ID',
        ];

        $client_strings = [
            'checking' => translate('Checking'),
            'working' => translate('Working'),
            'failed' => translate('Failed'),
            'not_set' => translate('Not set'),
            'auth_failed' => translate('Google refused this key. Check that the key is right, that this site is allowed under its HTTP referrer restrictions, and that Maps JavaScript API and billing are enabled.'),
            'no_answer' => translate('No answer from Google'),
            'load_failed' => translate('The Google Maps script could not be loaded.'),
            'map_id_missing' => translate('No Map ID is saved, so Google\'s test ID is used. Markers work, but production maps should use your own.'),
            'map_id_failed' => translate('Advanced markers are not available with this Map ID. Use a JavaScript vector Map ID from the same Google Cloud project.'),
        ];
    @endphp

    <div class="content container-fluid tps">
        @include('admin-views.business-settings.partials.third-party-header', [
            'icon' => 'tio-map',
            'title' => translate('messages.Third party apis'),
        ])

        @include('admin-views.business-settings.partials.map-tabs', ['current' => 'test'])

        <div class="py-2"></div>

        <div class="row g-3">
            <div class="col-lg-6">
                <div class="tps-card" id="map-client-test"
                     data-strings="{{ json_encode($client_strings) }}"
                     data-origin="{{ json_encode($probe_origin) }}"
                     data-map-id="{{ $map_id ? 1 : 0 }}">
                    <div class="tps-card__head">
                        <span class="tps-card__brand"><i class="tio-globe"></i></span>
                        <div class="tps-card__titles">
                            <h2 class="tps-card__title">{{ translate('Client key') }}</h2>
                            <p class="tps-card__subtitle">
                                {{ translate('Checked from this browser, the way the admin panel, vendor panel and website use it.') }}
                            </p>
                        </div>
                        <div class="tps-card__aside">
                            <button type="button" class="btn btn--primary btn-sm" id="map-client-retest"
                                    @if (empty($map_api_key) || $is_demo) disabled @endif>
                                <i class="tio-refresh"></i> {{ translate('Test again') }}
                            </button>
                        </div>
                    </div>

                    <div class="tps-card__body">
                        @if (empty($map_api_key))
                            <div class="tps-note tps-note--warn mb-4 align-items-center">
                                <i class="tio-warning"></i>
                                <div class="flex-grow-1">{{ translate('No client key is saved yet.') }}</div>
                                <a href="{{ route('admin.business-settings.third-party.config-setup') }}" class="btn btn-outline-primary btn-sm flex-shrink-0">
                                    <i class="tio-settings"></i> {{ translate('Map API config') }}
                                </a>
                            </div>
                        @endif

                        <ul class="tps-check-list">
                            @foreach ($client_checks as $key => $name)
                                <li class="tps-check" data-check="{{ $key }}">
                                    <div>
                                        <span class="tps-check__name">{{ $name }}</span>
                                        <span class="tps-check__detail d--none"></span>
                                    </div>
                                    <span class="tps-pill tps-pill--off">{{ translate('Not tested') }}</span>
                                </li>
                            @endforeach
                        </ul>

                        <div id="map-client-canvas" class="rounded border mt-4 d--none" style="height: 220px;"></div>

                        <p class="tps-field__hint mt-3 mb-0">
                            {{ translate('The Android and iOS apps restrict this key by app, so test them on a device.') }}
                        </p>
                    </div>
                </div>
            </div>

            <div class="col-lg-6">
                <form action="{{ route('admin.business-settings.third-party.config-test-run') }}" method="post" data-ajax-form>
                    @csrf
                    <div class="tps-card">
                        <div class="tps-card__head">
                            <span class="tps-card__brand"><i class="tio-cloud-outlined"></i></span>
                            <div class="tps-card__titles">
                                <h2 class="tps-card__title">{{ translate('Server key') }}</h2>
                                <p class="tps-card__subtitle">
                                    {{ translate('Checked from this server with one call to each API the backend uses. Google bills these calls.') }}
                                </p>
                            </div>
                            <div class="tps-card__aside">
                                <button type="submit" class="btn btn--primary btn-sm" @if (! $has_server_key || $is_demo) disabled @endif>
                                    <i class="tio-play-outlined"></i> {{ translate('Run test') }}
                                </button>
                            </div>
                        </div>

                        <div class="tps-card__body">
                            @unless ($has_server_key)
                                <div class="tps-note tps-note--warn mb-4 align-items-center">
                                    <i class="tio-warning"></i>
                                    <div class="flex-grow-1">{{ translate('No server key is saved yet.') }}</div>
                                    <a href="{{ route('admin.business-settings.third-party.config-setup') }}" class="btn btn-outline-primary btn-sm flex-shrink-0">
                                        <i class="tio-settings"></i> {{ translate('Map API config') }}
                                    </a>
                                </div>
                            @endunless

                            @include('admin-views.business-settings.partials._map-server-results', ['results' => null])
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection

@push('script_2')
    @if (! empty($map_api_key) && ! $is_demo)
        <script>
            "use strict";

            (function () {
                const card = document.getElementById('map-client-test');
                const strings = JSON.parse(card.dataset.strings);
                const origin = JSON.parse(card.dataset.origin);
                const destination = {lat: origin.lat + 0.01, lng: origin.lng + 0.01};
                const pills = {pending: 'tps-pill--off', pass: 'tps-pill--on', fail: 'tps-pill--fail', info: 'tps-pill--warn'};
                const labels = {pending: strings.checking, pass: strings.working, fail: strings.failed, info: strings.not_set};
                const checks = ['js', 'places', 'routes', 'map_id'];
                let authFailed = false;
                let states = {};

                function mark(check, state, detail) {
                    const row = card.querySelector('[data-check="' + check + '"]');
                    const pill = row.querySelector('.tps-pill');
                    const note = row.querySelector('.tps-check__detail');

                    states[check] = state;
                    pill.className = 'tps-pill ' + pills[state];
                    pill.textContent = labels[state];
                    note.textContent = detail || '';
                    note.classList.toggle('d--none', !detail);
                    note.classList.toggle('tps-check__detail--fail', state === 'fail');
                }

                function failAll(detail) {
                    authFailed = true;
                    mark('js', 'fail', detail);
                    checks.slice(1).forEach(function (check) {
                        if (states[check] !== 'fail') {
                            mark(check, 'fail');
                        }
                    });
                }

                function checkMapId(map) {
                    if (authFailed) {
                        return;
                    }
                    if (card.dataset.mapId !== '1') {
                        mark('map_id', 'info', strings.map_id_missing);
                    } else if (map.getMapCapabilities().isAdvancedMarkersAvailable) {
                        mark('map_id', 'pass');
                    } else {
                        mark('map_id', 'fail', strings.map_id_failed);
                    }
                }

                function errorText(error) {
                    return (error && (error.message || error.code)) || strings.no_answer;
                }

                function run() {
                    checks.forEach(function (check) {
                        mark(check, 'pending');
                    });

                    const canvas = document.getElementById('map-client-canvas');
                    canvas.classList.remove('d--none');
                    const map = GMaps.createMap(canvas, {center: origin, zoom: 14, disableDefaultUI: true});

                    const timer = setTimeout(function () {
                        if (states.js === 'pending') {
                            mark('js', 'fail', strings.no_answer);
                        }
                    }, 10000);

                    google.maps.event.addListenerOnce(map, 'tilesloaded', function () {
                        clearTimeout(timer);
                        if (authFailed) {
                            return;
                        }
                        mark('js', 'pass');
                        checkMapId(map);
                    });

                    map.addListener('mapcapabilities_changed', function () {
                        if (states.js === 'pass') {
                            checkMapId(map);
                        }
                    });

                    google.maps.importLibrary('places')
                        .then(function (lib) {
                            return lib.AutocompleteSuggestion.fetchAutocompleteSuggestions({input: 'Restaurant'});
                        })
                        .then(function () {
                            if (!authFailed) {
                                mark('places', 'pass');
                            }
                        })
                        .catch(function (error) {
                            mark('places', 'fail', errorText(error));
                        });

                    google.maps.importLibrary('routes')
                        .then(function (lib) {
                            return lib.RouteMatrix.computeRouteMatrix({
                                origins: [origin],
                                destinations: [destination],
                                travelMode: 'DRIVING',
                                fields: ['distanceMeters'],
                            });
                        })
                        .then(function () {
                            if (!authFailed) {
                                mark('routes', 'pass');
                            }
                        })
                        .catch(function (error) {
                            mark('routes', 'fail', errorText(error));
                        });
                }

                window.gm_authFailure = function () {
                    failAll(strings.auth_failed);
                };

                window.mapClientLoadFailed = function () {
                    failAll(strings.load_failed);
                };

                window.runMapClientTest = run;

                document.getElementById('map-client-retest').addEventListener('click', function () {
                    if (authFailed) {
                        window.location.reload();
                        return;
                    }
                    run();
                });

                checks.forEach(function (check) {
                    mark(check, 'pending');
                });
            })();
        </script>
        @include('partials._google-maps', ['callback' => 'runMapClientTest'])
        <script>
            "use strict";

            document.querySelector('script[src*="maps.googleapis.com/maps/api/js"]').addEventListener('error', function () {
                window.mapClientLoadFailed();
            });
        </script>
    @endif
@endpush
