@extends('layouts.vendor.app')

@section('title', translate('Dashboard'))

@section('content')
    @php($periods = ['all' => translate('All time'), 'this_year' => translate('This year'), 'this_month' => translate('This month'), 'this_week' => translate('This week')])
    <div class="content container-fluid mdb" id="rental-dashboard"
         data-statistics-url="{{ route('vendor.deliveryStatistics') }}"
         data-commission-url="{{ route('vendor.commissionOverview') }}"
         data-current-url="{{ url()->current() }}"
         data-currency="{{ \App\CentralLogics\Helpers::currency_symbol() }}"
         data-load-error="{{ translate('messages.Could not load this data. Please try again.') }}"
         data-retry-text="{{ translate('messages.Retry') }}">

        @if (auth('vendor')->check() || \App\CentralLogics\Helpers::employee_module_permission_check('dashboard'))
            @include('partials._page-head', [
                'title' => translate('Dashboard'),
                'icon' => asset('/public/assets/admin/img/rental/image_car.png'),
                'count' => null,
            ])

            <section class="mdb-card mb-3">
                <div class="mdb-card__head">
                    <div class="mdb-card__heading">
                        <span class="mdb-card__heading-icon mdb-tone--blue"><i class="tio-chart-bar-4"></i></span>
                        <h2 class="mdb-card__title">{{ translate('Trip statistics') }}</h2>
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
                    @include('rental::provider.dashboard._delivery-statistics')
                </div>
            </section>

            <section class="mdb-card mb-3">
                <div class="mdb-card__head">
                    <div class="mdb-card__heading">
                        <span class="mdb-card__heading-icon mdb-tone--teal"><i class="tio-chart-line-up"></i></span>
                        <h2 class="mdb-card__title">{{ translate('Earning statistics') }}</h2>
                    </div>
                    <select class="custom-select mdb-select commission_overview_stats_update" name="commission_overview" aria-label="{{ translate('Earning statistics') }}">
                        @foreach($periods as $value => $text)
                            <option value="{{ $value }}" {{ request('commission_overview', 'this_year') == $value ? 'selected' : '' }}>{{ $text }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mdb-card__body" id="commission-overview-board">
                    @include('rental::provider.dashboard._sale-chart')
                </div>
            </section>

            {{-- The store dashboard's two item rails, for vehicles: most booked and best rated. --}}
            <div class="mdb-grid mdb-grid--halves">
                <section class="mdb-card">
                    @include('partials._dashboard-item-cards', [
                        'title' => translate('Top booked vehicles'),
                        'icon' => 'tio-car',
                        'tone' => 'teal',
                        'view_all_url' => route('vendor.vehicle.list'),
                        'placeholder' => asset('public/assets/admin/img/160x160/img2.jpg'),
                        'metric_icon' => 'tio-car',
                        'metric_label' => translate('Trips'),
                        'empty_icon' => 'tio-car',
                        'empty_text' => translate('No top booked vehicles yet'),
                        'empty_sub' => translate('Vehicles will appear here once customers start booking trips'),
                        'rows' => $topBooked,
                    ])
                </section>
                <section class="mdb-card">
                    @include('partials._dashboard-item-cards', [
                        'title' => translate('Top rated vehicles'),
                        'icon' => 'tio-star-outlined',
                        'tone' => 'amber',
                        'view_all_url' => route('vendor.vehicle.list'),
                        'placeholder' => asset('public/assets/admin/img/160x160/img2.jpg'),
                        'metric_icon' => 'tio-star',
                        'metric_label' => translate('Ratings'),
                        'empty_icon' => 'tio-star-outlined',
                        'empty_text' => translate('No top rated vehicles yet'),
                        'empty_sub' => translate('Vehicles will appear here once customers leave reviews'),
                        'rows' => $topRated,
                    ])
                </section>
            </div>
        @else
            <div class="page-header">
                <h1 class="page-header-title">{{ translate('messages.welcome') }}, {{ auth('vendor_employee')->user()->f_name }}.</h1>
            </div>
        @endif
    </div>
@endsection

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('Modules/Rental/public/assets/css/admin/dashboard.css') }}">
@endpush

@push('script')
    <script src="{{ asset('/public/assets/admin/js/apex-charts/apexcharts.js') }}"></script>
@endpush

@push('script_2')
    <script src="{{ asset('Modules/Rental/public/assets/js/view-pages/provider/dashboard.js') }}"></script>
@endpush
