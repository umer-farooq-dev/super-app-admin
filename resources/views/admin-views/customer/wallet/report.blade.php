@php use App\CentralLogics\Helpers; @endphp
@extends('layouts.admin.app')

@section('title',translate('messages.Customer wallet report'))

@section('content')
    @php
        $wallet_filters = array_filter(request()->only(['transaction_type', 'customer_id', 'filter', 'from', 'to']), fn ($value) => !in_array($value, [null, '', 'all', 'all_time'], true));
        $wallet_filter_count = count(array_diff_key($wallet_filters, ['to' => true]));
        $transaction_type_labels = [
            'add_fund_by_admin' => translate('Add fund by admin'),
            'add_fund' => translate('Add fund by customer'),
            'order_refund' => translate('Refund order'),
            'loyalty_point' => translate('Customer loyalty point'),
            'order_place' => translate('Order place'),
            'CashBack' => translate('Cashback'),
            'referrer' => translate('Referrer'),
        ] + (addon_published_status('Rental') ? [
            'rental_deposit_payment' => translate('messages.rental_deposit_payment'),
            'rental_deposit_refund' => translate('messages.rental_deposit_refund'),
        ] : []);
        $duration_labels = [
            'all_time' => translate('All time'),
            'this_year' => translate('This year'),
            'previous_year' => translate('Previous year'),
            'this_month' => translate('This month'),
            'this_week' => translate('This week'),
            'custom' => translate('Custom'),
        ];
        $selected_customer = request('customer_id') ? \App\Models\User::find(request('customer_id')) : null;
        $credit = (float) $data[0]->total_credit;
        $debit = (float) $data[0]->total_debit;
        $balance = $credit - $debit;
        $wallet_kpis = [
            ['label' => translate('Balance'), 'icon' => 'tio-wallet-outlined', 'tone' => 'teal', 'value' => $balance, 'value_class' => $balance < 0 ? 'text-danger' : ''],
            ['label' => translate('Credit'), 'icon' => 'tio-arrow-downward', 'tone' => 'green', 'value' => $credit, 'value_class' => ''],
            ['label' => translate('messages.debit'), 'icon' => 'tio-arrow-upward', 'tone' => 'red', 'value' => $debit, 'value_class' => ''],
        ];
        $fund_segments = array_map(fn ($segment) => $segment + ['display' => Helpers::format_currency($segment['value'])], [
            ['name' => $transaction_type_labels['add_fund_by_admin'], 'tone' => 'teal', 'value' => (float) $data[0]->add_fund_total],
            ['name' => $transaction_type_labels['add_fund'], 'tone' => 'blue', 'value' => (float) $data[0]->add_fund],
            ['name' => $transaction_type_labels['order_refund'], 'tone' => 'amber', 'value' => (float) $data[0]->order_refund_total],
            ['name' => $transaction_type_labels['loyalty_point'], 'tone' => 'violet', 'value' => (float) $data[0]->loyalty_point_total],
            ['name' => $transaction_type_labels['CashBack'], 'tone' => 'green', 'value' => (float) $data[0]->CashBack],
            ['name' => $transaction_type_labels['referrer'], 'tone' => 'orange', 'value' => (float) $data[0]->referrer],
            ['name' => $transaction_type_labels['order_place'], 'tone' => 'red', 'value' => $debit],
        ]);
        $fund_total = array_sum(array_column($fund_segments, 'value'));
        $transaction_type_tones = [
            'order_refund' => 'danger',
            'rental_deposit_refund' => 'danger',
            'loyalty_point' => 'warning',
            'order_place' => 'info',
            'rental_deposit_payment' => 'info',
        ];
    @endphp
    <div class="content container-fluid">
        <div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h1 class="page-header-title">
                    <span class="page-header-icon">
                        <img src="{{asset('/public/assets/admin/img/outline/wallet.svg')}}" alt="">
                    </span>
                    <span>
                         {{translate('messages.Customer wallet report')}}
                    </span>
                </h1>
            </div>
            <a class="btn btn-sm btn-white min-height-40 filter-button-show" href="javascript:;"
               role="button" aria-expanded="false" aria-controls="datatableFilterSidebar">
                <i class="tio-filter-list mr-1"></i> {{ translate('messages.Filter') }}
                @if($wallet_filter_count)
                    <span class="badge badge-success badge-pill ml-1">{{ $wallet_filter_count }}</span>
                @endif
            </a>
        </div>

        <div class="mdb-kpis mdb-kpis--three mb-3">
            @foreach ($wallet_kpis as $kpi)
                <div class="mdb-kpi mdb-tone--{{ $kpi['tone'] }}">
                    <span class="mdb-kpi__top">
                        <span class="mdb-kpi__icon"><i class="{{ $kpi['icon'] }}"></i></span>
                    </span>
                    <span class="mdb-kpi__label">{{ $kpi['label'] }}</span>
                    <span class="mdb-kpi__value {{ $kpi['value_class'] }}">{{ Helpers::format_currency($kpi['value']) }}</span>
                </div>
            @endforeach
        </div>

        <section class="mdb-card mb-3">
            <div class="mdb-card__head">
                <div class="mdb-card__heading">
                    <span class="mdb-card__heading-icon mdb-tone--violet"><i class="tio-chart-donut-2"></i></span>
                    <h2 class="mdb-card__title">{{ translate('Fund statistics') }}</h2>
                </div>
            </div>
            <div class="mdb-card__body">
                <div class="row g-3 align-items-center">
                    <div class="col-lg-5">
                        <div class="mdb-donut">
                            <div class="mdb-chart" id="wallet-fund-chart" data-series="{{ json_encode($fund_segments) }}"></div>
                            <div class="mdb-donut__center">
                                <span class="mdb-donut__total">{{ Helpers::number_format_short($fund_total) }}</span>
                                <span class="mdb-donut__caption">{{ translate('Total') }}</span>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-7">
                        <ul class="mdb-legend mt-0">
                            @foreach ($fund_segments as $segment)
                                <li class="mdb-legend__item mdb-tone--{{ $segment['tone'] }}">
                                    <span class="mdb-dot"></span>
                                    <span class="mdb-legend__label">{{ $segment['name'] }}</span>
                                    <span class="mdb-legend__value">{{ $segment['display'] }}</span>
                                    <span class="mdb-legend__share">{{ $fund_total > 0 ? round($segment['value'] / $fund_total * 100) : 0 }}%</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            </div>
        </section>

        <div class="card">
            <div class="card-header border-0 py-2">
                <div class="search--button-wrapper">
                    @include('partials._table-head', [
                        'title' => translate('Transactions'),
                        'count' => $transactions->total(),
                    ])
                    <form action="{{ route('admin.users.customer.wallet.report') }}" method="get" class="search-form">
                        @foreach($wallet_filters as $name => $value)
                            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                        @endforeach
                        <div class="input-group input--group">
                            <input type="search" name="search" class="form-control"
                                   placeholder="{{ translate('Search by name, email or phone') }}"
                                   aria-label="{{ translate('messages.Search') }}" value="{{ request()?->search }}">
                            <button type="submit" class="btn btn--secondary"><i class="tio-search"></i></button>
                        </div>
                    </form>
                    @if(request()->input('search'))
                        <a class="btn btn--reset" href="{{ request()->fullUrlWithoutQuery(['search', 'page']) }}"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</a>
                    @endif
                    <div class="hs-unfold">
                        <a class="js-hs-unfold-invoker btn btn-sm btn-white dropdown-toggle min-height-40"
                           href="javascript:;"
                           data-hs-unfold-options='{
                                "target": "#usersExportDropdown",
                                "type": "css-animation"
                            }'>
                            <i class="tio-download-to mr-1"></i> {{ translate('messages.Export') }}
                        </a>

                        <div id="usersExportDropdown"
                             class="hs-unfold-content dropdown-unfold dropdown-menu dropdown-menu-sm-right">
                            <span class="dropdown-header">{{ translate('messages.Download options') }}</span>
                            <a id="export-excel" class="dropdown-item"
                               href="{{ route('admin.users.customer.wallet.export', array_merge(request()->query(), ['type' => 'excel'])) }}">
                                <img class="avatar avatar-xss avatar-4by3 mr-2"
                                     src="{{ asset('public/assets/admin/svg/components/excel.svg') }}"
                                     alt="Excel">
                                Excel
                            </a>
                            <a id="export-csv" class="dropdown-item"
                               href="{{ route('admin.users.customer.wallet.export', array_merge(request()->query(), ['type' => 'csv'])) }}">
                                <img class="avatar avatar-xss avatar-4by3 mr-2"
                                     src="{{ asset('public/assets/admin/svg/components/placeholder-csv-format.svg') }}"
                                     alt="CSV">
                                CSV
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card-body p-0">
                <div class="table-responsive">
                    <table id="datatable"
                           class="table table-thead-bordered table-align-middle card-table table-nowrap">
                        <thead class="thead-light">
                        <tr>
                            <th class="border-0">{{ translate('messages.Transaction ID') }}</th>
                            <th class="border-0">{{ translate('Customer information') }}</th>
                            <th class="border-0 col--numeric">{{ translate('Credit') }}</th>
                            <th class="border-0 col--numeric">{{ translate('messages.debit') }}</th>
                            <th class="border-0 col--numeric">{{ translate('messages.Bonus') }}</th>
                            <th class="border-0 col--numeric">{{ translate('Balance') }}</th>
                            <th class="border-0">{{ translate('Transaction type') }}</th>
                            <th class="border-0">{{ translate('Reference') }}</th>
                            <th class="border-0">{{ translate('messages.Created at') }}</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach($transactions as $wt)
                            <tr>
                                <td><span class="text-title">{{ $wt->transaction_id }}</span></td>
                                <td>
                                    @if($wt->user)
                                        <a class="d-block text-title text--hover text-truncate max-w-215px"
                                           href="{{ route('admin.users.customer.view', ['user_id' => $wt->user_id]) }}"
                                           title="{{ trim($wt->user->f_name . ' ' . $wt->user->l_name) }}">{{ trim($wt->user->f_name . ' ' . $wt->user->l_name) }}</a>
                                        <small class="d-block text-muted">{{ $wt->user->phone ?: $wt->user->email }}</small>
                                    @else
                                        <span class="text-muted">{{ translate('No data found') }}</span>
                                    @endif
                                </td>
                                <td class="col--numeric {{ $wt->credit > 0 ? 'text-success' : '' }}">{{ Helpers::format_currency($wt->credit) }}</td>
                                <td class="col--numeric {{ $wt->debit > 0 ? 'text-danger' : '' }}">{{ Helpers::format_currency($wt->debit) }}</td>
                                <td class="col--numeric">{{ Helpers::format_currency($wt->admin_bonus) }}</td>
                                <td class="col--numeric text-title">{{ Helpers::format_currency($wt->balance) }}</td>
                                <td>
                                    <span class="badge badge-soft-{{ $transaction_type_tones[$wt->transaction_type] ?? 'success' }}">
                                        {{ $transaction_type_labels[$wt->transaction_type] ?? ucfirst(str_replace('_', ' ', $wt->transaction_type)) }}
                                    </span>
                                </td>
                                <td class="text-capitalize">{{ $wt->reference ? str_replace('_', ' ', $wt->reference) : translate('messages.N/A') }}</td>
                                <td>
                                    <span class="table-when">
                                        <span class="table-when__day">{{ Helpers::date_format($wt->created_at) }}</span>
                                        <span class="table-when__ago" title="{{ Helpers::time_date_format($wt->created_at) }}">{{ Helpers::time_format($wt->created_at) }}</span>
                                    </span>
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            @if(count($transactions) !== 0)
                <hr>
            @endif
            <div class="page-area">
                {!! $transactions->withQueryString()->links() !!}
            </div>
            @if(count($transactions) === 0)
                <div class="empty--data">
                    <img src="{{asset('/public/assets/admin/svg/illustrations/sorry.svg')}}" alt="public">
                    <h5>
                        {{translate('No data found')}}
                    </h5>
                </div>
            @endif
        </div>
    </div>

    <div id="datatableFilterSidebar" class="filter-drawer sidebar sidebar-bordered sidebar-box-shadow">
        <div class="card card-lg sidebar-card sidebar-footer-fixed">
            @include('partials._filter-drawer-head', [
                'fd_title' => translate('Transaction filter'),
            ])

            <form class="card-body sidebar-body sidebar-scrollbar" method="get" action="{{ route('admin.users.customer.wallet.report') }}" id="wallet_filter_form">
                @if(request('search'))
                    <input type="hidden" name="search" value="{{ request('search') }}">
                @endif

                <small class="text-cap mb-3">{{ translate('Add fund type') }}</small>
                <select name="transaction_type" class="form-control js-select2-custom">
                    <option value="all">{{ translate('All transactions') }}</option>
                    @foreach($transaction_type_labels as $value => $label)
                        <option value="{{ $value }}" {{ request('transaction_type') === $value ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>

                <hr class="my-4">

                <small class="text-cap mb-3">{{ translate('Customer') }}</small>
                <select name="customer_id" class="form-control js-wallet-customer-select" data-placeholder="{{ translate('Select customer') }}">
                    <option value="">{{ translate('Select customer') }}</option>
                    @if($selected_customer)
                        <option value="{{ $selected_customer->id }}" selected>{{ $selected_customer->f_name . ' ' . $selected_customer->l_name }} ({{ $selected_customer->phone }})</option>
                    @endif
                </select>

                <hr class="my-4">

                <small class="text-cap mb-3">{{ translate('Duration') }}</small>
                <select name="filter" class="form-control js-select2-custom" id="wallet_duration">
                    @foreach($duration_labels as $value => $label)
                        <option value="{{ $value }}" {{ $filter === $value ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>

                <div class="fd-daterange mt-3 {{ $filter === 'custom' ? '' : 'd-none' }}" id="wallet_custom_range">
                    <div class="fd-daterange__field">
                        <label class="fd-sublabel" for="wallet_from_date">{{ translate('From') }}</label>
                        <input type="date" name="from" class="form-control" id="wallet_from_date" value="{{ request('from') }}" {{ $filter === 'custom' ? 'required' : 'disabled' }}>
                    </div>
                    <div class="fd-daterange__field">
                        <label class="fd-sublabel" for="wallet_to_date">{{ translate('To') }}</label>
                        <input type="date" name="to" class="form-control" id="wallet_to_date" value="{{ request('to') }}" {{ $filter === 'custom' ? 'required' : 'disabled' }}>
                    </div>
                </div>

                <div class="card-footer sidebar-footer">
                    <div class="row gx-2">
                        <div class="col">
                            <a class="btn btn-block btn-white" href="{{ request()->fullUrlWithoutQuery(['transaction_type', 'customer_id', 'filter', 'from', 'to', 'page']) }}">
                                <i class="tio-clear-circle-outlined"></i> {{ translate('Clear all') }}
                            </a>
                        </div>
                        <div class="col">
                            <button type="submit" class="btn btn-block btn-primary"><i class="tio-filter-list"></i> {{ translate('Apply filters') }}</button>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>
@endsection

@push('script')
    <script src="{{asset('/public/assets/admin/js/apex-charts/apexcharts.js')}}"></script>
@endpush

@push('script_2')
    <script>
        "use strict";
        $(function () {
            const element = document.getElementById("wallet-fund-chart");
            if (!element) {
                return;
            }
            const primary = (getComputedStyle(document.documentElement).getPropertyValue("--primary-clr") || "").trim() || "#107980";
            const tones = {
                teal: primary,
                amber: "#e8a33d",
                blue: "#3f8ce8",
                violet: "#7c5cdb",
                green: "#1f9d6b",
                red: "#e5484d",
                orange: "#f2774b",
            };
            let segments = [];
            try {
                segments = JSON.parse(element.dataset.series || "[]");
            } catch (error) {
                segments = [];
            }
            const total = segments.reduce(function (sum, item) {
                return sum + item.value;
            }, 0);
            new ApexCharts(element, {
                chart: {type: "donut", width: 260, height: 260, fontFamily: getComputedStyle(document.body).fontFamily},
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
                tooltip: {
                    enabled: total > 0,
                    y: {
                        formatter: function (value, options) {
                            return segments[options.seriesIndex] ? segments[options.seriesIndex].display : value;
                        },
                    },
                },
                states: {hover: {filter: {type: total > 0 ? "darken" : "none", value: 0.92}}},
                plotOptions: {pie: {expandOnClick: false, donut: {size: "76%"}}},
            }).render();
        });
        $(function () {
            $('.js-wallet-customer-select').select2({
                ajax: {
                    url: '{{ route('admin.users.customer.select-list') }}',
                    data: function (params) {
                        return {
                            q: params.term,
                            all: true,
                            page: params.page
                        };
                    },
                    processResults: function (data) {
                        return {
                            results: data
                        };
                    }
                }
            });

            $('#wallet_duration').on('change', function () {
                var custom = $(this).val() === 'custom';
                $('#wallet_custom_range').toggleClass('d-none', !custom).find('input').prop('disabled', !custom).prop('required', custom);
            });
        });
    </script>
@endpush
