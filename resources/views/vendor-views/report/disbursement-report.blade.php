@extends('layouts.vendor.app')

@section('title', translate('Disbursement report'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/view-pages/disbursement.css') }}">
@endpush

@section('content')
    <div class="content container-fluid sdb">
        <div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h1 class="page-header-title">
                    <span class="page-header-icon">
                        <img src="{{ asset('public/assets/admin/img/report/new/disburstment.png') }}" alt="">
                    </span>
                    <span>{{ translate('Disbursement report') }}</span>
                </h1>
            </div>
            <a class="btn btn-sm btn-white min-height-40 filter-button-show" href="javascript:;"
               role="button" aria-expanded="false" aria-controls="datatableFilterSidebar">
                <i class="tio-filter-list mr-1"></i> {{ translate('messages.Filter') }}
                @if ($active_filter_count)
                    <span class="badge badge-success badge-pill ml-1">{{ $active_filter_count }}</span>
                @endif
            </a>
        </div>

        <div class="mdb-kpis mb-20">
            <div class="mdb-kpi mdb-tone--teal">
                <span class="mdb-kpi__top">
                    <span class="mdb-kpi__icon"><i class="tio-layers-outlined"></i></span>
                </span>
                <span class="mdb-kpi__label">{{ translate('messages.Payouts in this period') }}</span>
                <span class="mdb-kpi__value">{{ $payout_total }}</span>
            </div>
            @foreach ($payout_cards as $card)
                <div class="mdb-kpi mdb-tone--{{ $card['tone'] }}">
                    <span class="mdb-kpi__top">
                        <span class="mdb-kpi__icon"><i class="{{ $card['icon'] }}"></i></span>
                    </span>
                    <span class="mdb-kpi__label">{{ $card['label'] }}</span>
                    <span class="mdb-kpi__value">{{ $card['amount'] }}</span>
                    <span class="mdb-kpi__foot">{{ $card['payouts'] }}</span>
                </div>
            @endforeach
        </div>

        <div class="card">
            <div class="card-header border-0 py-2">
                <div class="search--button-wrapper">
                    @include('partials._table-head', [
                        'title' => translate('Total disbursements'),
                        'count' => $disbursements->total(),
                        'count_id' => 'countItems',
                    ])
                    <form class="search-form">
                        @foreach (request()->only(['filter', 'from', 'to', 'status', 'payment_method_id']) as $param => $param_value)
                            <input type="hidden" name="{{ $param }}" value="{{ $param_value }}">
                        @endforeach
                        <div class="input--group input-group input-group-merge input-group-flush">
                            <input type="search" class="form-control" value="{{ request('search') }}" placeholder="{{ translate('messages.Search by payout ID') }}" name="search">
                            <button type="submit" class="btn btn--secondary"><i class="tio-search"></i></button>
                        </div>
                    </form>
                    <div class="hs-unfold">
                        <a class="js-hs-unfold-invoker btn btn-sm btn-white dropdown-toggle min-height-40" href="javascript:;"
                           data-hs-unfold-options='{"target": "#usersExportDropdown", "type": "css-animation"}'>
                            <i class="tio-download-to mr-1"></i> {{ translate('messages.Export') }}
                        </a>
                        <div id="usersExportDropdown" class="hs-unfold-content dropdown-unfold dropdown-menu dropdown-menu-sm-right">
                            <span class="dropdown-header">{{ translate('messages.Download options') }}</span>
                            <a id="export-excel" class="dropdown-item" href="{{ route('vendor.report.disbursement-report-export', array_merge(request()->query(), ['type' => 'excel'])) }}">
                                <img class="avatar avatar-xss avatar-4by3 mr-2" src="{{ asset('public/assets/admin/svg/components/excel.svg') }}" alt="">
                                Excel
                            </a>
                            <a id="export-csv" class="dropdown-item" href="{{ route('vendor.report.disbursement-report-export', array_merge(request()->query(), ['type' => 'csv'])) }}">
                                <img class="avatar avatar-xss avatar-4by3 mr-2" src="{{ asset('public/assets/admin/svg/components/placeholder-csv-format.svg') }}" alt="">
                                CSV
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card-body p-0">
                <div class="table-responsive datatable-custom">
                    <table class="table table-hover table-borderless table-thead-bordered table-nowrap table-align-middle card-table">
                        <thead class="thead-light">
                            <tr>
                                <th>{{ translate('messages.Payout ID') }}</th>
                                <th>{{ translate('messages.Created at') }}</th>
                                <th class="col--numeric">{{ translate('Disburse amount') }}</th>
                                <th>{{ translate('messages.Payment method') }}</th>
                                <th>{{ translate('messages.Status') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($disbursements as $disbursement)
                                @php($row = $display[$disbursement->id])
                                <tr>
                                    <td><span class="sdb-id">#{{ $disbursement->disbursement_id }}</span></td>
                                    <td>
                                        <span class="table-when">
                                            <span class="table-when__day">{{ $row['date'] }}</span>
                                            <span class="table-when__ago text-uppercase">{{ $row['time'] }}</span>
                                        </span>
                                    </td>
                                    <td class="col--numeric">
                                        <span class="sdb-amount">{{ $row['amount'] }}</span>
                                    </td>
                                    <td>
                                        <span class="sdb-method">
                                            <i class="tio-credit-card"></i>
                                            <span class="sdb-method__text">
                                                @if ($disbursement->withdraw_method)
                                                    <span class="sdb-method__name">{{ $disbursement->withdraw_method->method_name }}</span>
                                                    @if ($row['account'])
                                                        <span class="sdb-method__acc">{{ $row['account'] }}</span>
                                                    @endif
                                                @else
                                                    <span class="sdb-method__name">{{ translate('messages.Payment method removed') }}</span>
                                                @endif
                                            </span>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="sdb-status">
                                            @include('admin-views.disbursement.partials._status-pill', ['status' => $disbursement->status])
                                            @if ($row['processed_at'])
                                                <span class="sdb-status__when">{{ translate('messages.Processed') }}: {{ $row['processed_at'] }}</span>
                                            @endif
                                        </span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if (count($disbursements) === 0)
                    @include('admin-views.disbursement.partials._empty', [
                        'empty_title' => translate('messages.No payout found'),
                        'empty_body' => $is_filtered
                            ? translate('messages.Nothing matches this filter. Try another status, payment method or date range.')
                            : translate('messages.Your payouts appear here once the admin runs a disbursement.'),
                    ])
                @else
                    <div class="page-area px-4 pb-3">
                        {!! $disbursements->links() !!}
                    </div>
                @endif
            </div>
        </div>
    </div>

    <div id="datatableFilterSidebar" class="filter-drawer sidebar sidebar-bordered sidebar-box-shadow">
        <div class="card card-lg sidebar-card sidebar-footer-fixed">
            @include('partials._filter-drawer-head', [
                'fd_title' => translate('Disbursement filter'),
            ])

            <form class="card-body sidebar-body sidebar-scrollbar" action="{{ route('vendor.report.disbursement-report') }}" method="GET" id="disbursement_filter_form" data-date-range>
                @if (request('search'))
                    <input type="hidden" name="search" value="{{ request('search') }}">
                @endif

                <small class="text-cap mb-3">{{ translate('messages.Payment method') }}</small>
                <div class="form-group">
                    <select name="payment_method_id" id="payment_method_id" class="form-control">
                        <option value="all">{{ translate('All payment method') }}</option>
                        @foreach ($withdrawal_methods as $item)
                            <option value="{{ $item['id'] }}" @selected((string) $payment_method_id === (string) $item['id'])>{{ $item['method_name'] }}</option>
                        @endforeach
                    </select>
                </div>

                <small class="text-cap mb-3">{{ translate('messages.Status') }}</small>
                <div class="form-group">
                    <select name="status" id="payout_status" class="form-control">
                        <option value="all" @selected($status === 'all')>{{ translate('All status') }}</option>
                        <option value="pending" @selected($status === 'pending')>{{ translate('messages.Pending') }}</option>
                        <option value="completed" @selected($status === 'completed')>{{ translate('messages.Completed') }}</option>
                        <option value="canceled" @selected($status === 'canceled')>{{ translate('messages.Canceled') }}</option>
                    </select>
                </div>

                <small class="text-cap mb-3">{{ translate('Date range') }}</small>
                <div class="form-group">
                    <select name="filter" id="payout_filter" class="form-control" data-date-range-select>
                        <option value="all_time" @selected(($filter ?? 'all_time') === 'all_time')>{{ translate('All time') }}</option>
                        <option value="this_week" @selected($filter === 'this_week')>{{ translate('This week') }}</option>
                        <option value="this_month" @selected($filter === 'this_month')>{{ translate('This month') }}</option>
                        <option value="this_year" @selected($filter === 'this_year')>{{ translate('This year') }}</option>
                        <option value="previous_year" @selected($filter === 'previous_year')>{{ translate('Previous year') }}</option>
                        <option value="custom" @selected($is_custom)>{{ translate('Custom range') }}</option>
                    </select>
                </div>

                <div class="form-group" data-custom-date @if (!$is_custom) hidden @endif>
                    <div class="fd-daterange">
                        <div>
                            <label class="fd-sublabel" for="from_date">{{ translate('Start date') }}</label>
                            <input type="date" name="from" id="from_date" class="form-control" value="{{ $from }}" @required($is_custom) @disabled(!$is_custom)>
                        </div>
                        <div>
                            <label class="fd-sublabel" for="to_date">{{ translate('End date') }}</label>
                            <input type="date" name="to" id="to_date" class="form-control" value="{{ $to }}" @required($is_custom) @disabled(!$is_custom)>
                        </div>
                    </div>
                </div>

                <div class="card-footer sidebar-footer">
                    <div class="row gx-2">
                        <div class="col">
                            <a class="btn btn-block btn-white" href="{{ route('vendor.report.disbursement-report', array_filter(request()->only('search'))) }}">
                                <i class="tio-clear-circle-outlined"></i> {{ translate('Clear all') }}
                            </a>
                        </div>
                        <div class="col">
                            <button type="submit" class="btn btn-block btn-primary">
                                <i class="tio-filter-list"></i> {{ translate('messages.Filter') }}
                            </button>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>
@endsection

@push('script_2')
    <script src="{{ asset('public/assets/admin/js/view-pages/vendor/report.js') }}"></script>
@endpush
