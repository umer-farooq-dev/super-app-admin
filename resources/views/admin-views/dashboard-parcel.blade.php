@extends('layouts.admin.app')

@section('title',\App\CentralLogics\Helpers::get_business_settings('business_name', false)??translate('Dashboard'))

@push('css_or_js')
    <meta name="csrf-token" content="{{ csrf_token() }}">
@endpush

@section('content')
    @php($stat_periods = ['overall' => translate('Overall'), 'today' => translate('Today')])
    @php($user_periods = ['overall' => translate('Overall'), 'this_year' => translate('This year'), 'this_month' => translate('This month'), 'this_week' => translate('This week')])

    <div class="content container-fluid mdb" id="module-dashboard"
         data-order-url="{{ route('admin.dashboard-stats.order') }}"
         data-zone-url="{{ route('admin.dashboard-stats.zone') }}"
         data-user-overview-url="{{ route('admin.dashboard-stats.user-overview') }}"
         data-commission-url="{{ route('admin.dashboard-stats.commission-overview') }}"
         data-deferred-url="{{ route('admin.dashboard-stats.sections') }}"
         data-error-text="{{ translate('messages.Could not load this data. Please try again.') }}"
         data-currency="{{ \App\CentralLogics\Helpers::currency_symbol() }}">
        @if(auth('admin')->user()->role_id == 1 || \App\CentralLogics\Helpers::module_permission_check('dashboard'))
            @include('partials._page-head', [
                'title' => Config::get('module.current_module_name') . ' · ' . translate('Dashboard'),
                'icon' => Config::get('module.current_module_icon'),
                'count' => null,
                'actions' => 'admin-views.partials._dashboard-zone-select',
            ])

            <section class="mdb-card mb-3">
                <div class="mdb-card__head">
                    <div class="mdb-card__heading">
                        <span class="mdb-card__heading-icon mdb-tone--blue"><i class="tio-chart-bar-4"></i></span>
                        <h2 class="mdb-card__title">{{ translate('Order statistics') }}</h2>
                    </div>
                    <div class="mdb-segmented" role="radiogroup" aria-label="{{ translate('Order statistics') }}">
                        @foreach($stat_periods as $value => $text)
                            <label>
                                <input type="radio" name="statistics" value="{{ $value }}" class="order_stats_update sr-only" {{ $params['statistics_type'] == $value ? 'checked' : '' }}>
                                <span>{{ $text }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>
                <div class="mdb-card__body" id="order_stats">
                    @if(! empty($data['order_stats_pending']))
                        @include('admin-views.partials._dashboard-deferred', ['section' => 'order_stats'])
                    @else
                        @include('admin-views.partials._dashboard-order-stats-parcel', ['data' => $data])
                    @endif
                </div>
            </section>

            <div class="mdb-grid mdb-grid--charts">
                <section class="mdb-card" id="sales-chart-section">
                    @include('admin-views.partials._monthly-earning-graph')
                </section>
                <section class="mdb-card">
                    <div class="mdb-card__head">
                        <div class="mdb-card__heading">
                            <span class="mdb-card__heading-icon mdb-tone--violet"><i class="tio-chart-donut-2"></i></span>
                            <h2 class="mdb-card__title">{{ translate('User statistics') }}</h2>
                        </div>
                        <select class="custom-select mdb-select user_overview_stats_update" name="user_overview" aria-label="{{ translate('User statistics') }}">
                            @foreach($user_periods as $value => $text)
                                <option value="{{ $value }}" {{ $params['user_overview'] == $value ? 'selected' : '' }}>{{ $text }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mdb-card__body" id="user-overview-board">
                        @include('admin-views.partials._user-overview-chart-parcel', ['data' => $data])
                    </div>
                </section>
            </div>

            <div class="mdb-grid mdb-grid--halves">
                <section class="mdb-card" id="top-deliveryman-view">
                    @include('admin-views.partials._top-deliveryman', ['top_deliveryman' => $data['top_deliveryman']])
                </section>
                <section class="mdb-card" id="top-customer-view">
                    @if($data['top_customers'] === null)
                        @include('admin-views.partials._dashboard-deferred', ['section' => 'top_customers'])
                    @else
                        @include('admin-views.partials._top-customer', ['top_customers' => $data['top_customers']])
                    @endif
                </section>
            </div>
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
@endpush
