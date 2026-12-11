@extends('layouts.admin.app')

@section('title', translate('messages.Car Rental Module Dashboard'))

@section('dashboard')
show active
@endsection

@section('content')
    @php($periods = ['all' => translate('All time'), 'this_year' => translate('This year'), 'this_month' => translate('This month'), 'this_week' => translate('This week')])
    <div class="content container-fluid mdb" id="rental-dashboard"
         data-dashboard-url="{{ route('admin.rental.dashboard') }}"
         data-trip-type-url="{{ route('admin.rental.dashboard-stats.trip_by_trip_type') }}"
         data-commission-url="{{ route('admin.rental.dashboard-stats.commission_overview') }}"
         data-current-url="{{ url()->current() }}"
         data-currency="{{ \App\CentralLogics\Helpers::currency_symbol() }}"
         data-load-error="{{ translate('messages.Could not load this data. Please try again.') }}"
         data-retry-text="{{ translate('messages.Retry') }}">
        @include('partials._page-head', [
            'title' => Config::get('module.current_module_name') . ' · ' . translate('Dashboard'),
            'icon' => Config::get('module.current_module_icon'),
            'count' => null,
            'actions' => 'admin-views.partials._dashboard-zone-select',
            'params' => ['zone_id' => request('zone_id')],
        ])

        <section class="mdb-card mb-3">
            <div class="mdb-card__head">
                <div class="mdb-card__heading">
                    <span class="mdb-card__heading-icon mdb-tone--blue"><i class="tio-chart-bar-4"></i></span>
                    <h2 class="mdb-card__title">{{ translate('Trip statistics') }}</h2>
                    <span class="badge badge-soft-primary m-0">{{ translate('Zone') }}: <span id="zoneName">{{ $zoneName }}</span></span>
                </div>
                <div class="mdb-segmented" role="radiogroup" aria-label="{{ translate('Trip statistics') }}">
                    @foreach($periods as $value => $text)
                        <label>
                            <input type="radio" name="statistics_type" value="{{ $value }}" class="trip_stats_update sr-only" {{ request('statistics_type', 'all') == $value ? 'checked' : '' }}>
                            <span>{{ $text }}</span>
                        </label>
                    @endforeach
                </div>
            </div>
            <div class="mdb-card__body" id="deliveryStatistics">
                @include('rental::admin.partials.delivery-statistics')
            </div>
        </section>

        <div class="mdb-grid mdb-grid--charts">
            <section class="mdb-card">
                <div class="mdb-card__head">
                    <div class="mdb-card__heading">
                        <span class="mdb-card__heading-icon mdb-tone--teal"><i class="tio-chart-line-up"></i></span>
                        <h2 class="mdb-card__title">{{ translate('Earning statistics') }}</h2>
                    </div>
                    <select class="custom-select mdb-select commission_overview_stats_update" name="commission_overview" aria-label="{{ translate('Earning statistics') }}">
                        @foreach($periods as $value => $text)
                            <option value="{{ $value }}" {{ request('commission_overview', 'all') == $value ? 'selected' : '' }}>{{ $text }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mdb-card__body" id="commission-overview-board">
                    @include('rental::admin.partials.sale-chart')
                </div>
            </section>
            <section class="mdb-card">
                <div class="mdb-card__head">
                    <div class="mdb-card__heading">
                        <span class="mdb-card__heading-icon mdb-tone--violet"><i class="tio-chart-donut-2"></i></span>
                        <h2 class="mdb-card__title">{{ translate('Trip type') }}</h2>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <select class="custom-select mdb-select user_overview_stats_update" name="trip_driven_by" aria-label="{{ translate('Rent type') }}">
                            @foreach(['all' => translate('All rent types'), 'driver' => translate('Driver driven'), 'self' => translate('Self driven')] as $value => $text)
                                <option value="{{ $value }}" {{ request('trip_driven_by', 'all') == $value ? 'selected' : '' }}>{{ $text }}</option>
                            @endforeach
                        </select>
                        <select class="custom-select mdb-select user_overview_stats_update" name="trip_overview" aria-label="{{ translate('Trip type') }}">
                            @foreach($periods as $value => $text)
                                <option value="{{ $value }}" {{ request('trip_overview', 'all') == $value ? 'selected' : '' }}>{{ $text }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="mdb-card__body" id="trip-overview-board">
                    @include('rental::admin.partials.by-trip-type', ['totalCount' => $typeTotal])
                </div>
            </section>
        </div>

        <div class="mdb-grid mdb-grid--halves">
            <section class="mdb-card" id="topCustomers">
                @include('rental::admin.partials.top-customers')
            </section>
            <section class="mdb-card" id="topProviders">
                @include('rental::admin.partials.top-providers')
            </section>
        </div>
    </div>
@endsection

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('Modules/Rental/public/assets/css/admin/dashboard.css') }}">
@endpush

@push('script')
    <script src="{{ asset('/public/assets/admin/js/apex-charts/apexcharts.js') }}"></script>
@endpush

@push('script_2')
    <script src="{{ asset('Modules/Rental/public/assets/js/admin/view-pages/dashboard.js') }}"></script>
@endpush
