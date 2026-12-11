@extends('layouts.vendor.app')

@section('title', translate('Expense report'))

@push('css_or_js')
@endpush

@section('content')
    <div class="content container-fluid">
        <div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h1 class="page-header-title">
                    <span class="page-header-icon">
                        <img src="{{ asset('public/assets/admin/img/outline/report.svg') }}" alt="">
                    </span>
                    <span>{{ translate('Expense report') }}</span>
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

        @include('vendor-views.report.partials._module-tabs', [
            'tabs' => $tabs,
            'tab' => $tab,
            'route' => 'vendor.report.expense-report',
        ])

        <div class="card mb-3">
            <div class="card-body d-flex flex-wrap align-items-center gap-4">
                <div class="pr-4 border-right">
                    <span class="d-block fs-12 text-muted text-uppercase">{{ translate('messages.Total expense') }}</span>
                    <span class="d-block h2 mb-0 text--title">{{ $summary_total }}</span>
                    <span class="d-block fs-12 text-muted">{{ translate('messages.Entries') }}: {{ $summary_entries }}</span>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    @foreach ($summary_chips as $chip)
                        <span class="cell-chip">{{ $chip['label'] }} &middot; {{ $chip['amount'] }}</span>
                    @endforeach
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header border-0 py-2">
                <div class="search--button-wrapper">
                    @include('partials._table-head', [
                        'title' => translate('messages.Expense lists'),
                        'count' => $expense->total(),
                        'count_id' => 'countItems',
                    ])
                    <form class="search-form">
                        @foreach (request()->only(['filter', 'from', 'to', 'tab', 'store_id']) as $param => $param_value)
                            <input type="hidden" name="{{ $param }}" value="{{ $param_value }}">
                        @endforeach
                        <div class="input--group input-group input-group-merge input-group-flush">
                            <input name="search" value="{{ request()->search ?? null }}" type="search" class="form-control"
                                   placeholder="{{ $is_rental ? translate('Search by trip ID') : ($is_service ? translate('Search by booking ID') : translate('Search by order ID, phone number or customer name')) }}">
                            <button type="submit" class="btn btn--secondary"><i class="tio-search"></i></button>
                        </div>
                    </form>
                    <div class="hs-unfold">
                        <a class="js-hs-unfold-invoker btn btn-sm btn-white dropdown-toggle min-height-40" href="javascript:;"
                            data-hs-unfold-options='{"target": "#usersExportDropdown", "type": "css-animation"}'>
                            <i class="tio-download-to mr-1"></i> {{ translate('Export') }}
                        </a>
                        <div id="usersExportDropdown" class="hs-unfold-content dropdown-unfold dropdown-menu dropdown-menu-sm-right">
                            <span class="dropdown-header">{{ translate('Download options') }}</span>
                            <a id="export-excel" class="dropdown-item" href="{{ route('vendor.report.expense-export', array_merge(request()->query(), ['type' => 'excel'])) }}">
                                <img class="avatar avatar-xss avatar-4by3 mr-2" src="{{ asset('public/assets/admin/svg/components/excel.svg') }}" alt="">
                                Excel
                            </a>
                            <a id="export-csv" class="dropdown-item" href="{{ route('vendor.report.expense-export', array_merge(request()->query(), ['type' => 'csv'])) }}">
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
                                <th>{{ $is_rental ? translate('Trip ID') : ($is_service ? translate('Booking ID') : translate('messages.Order ID')) }}</th>
                                <th>{{ translate('Date & time') }}</th>
                                <th>{{ translate('Expense type') }}</th>
                                <th>{{ translate('messages.Customer') }}</th>
                                <th class="col--numeric">{{ translate('messages.Amount') }}</th>
                            </tr>
                        </thead>
                        <tbody id="set-rows">
                            @foreach ($expense as $exp)
                                @php($row = $display[$exp->id])
                                <tr>
                                    <td>
                                        @if ($is_rental)
                                            @if ($exp->trip_id)
                                                <a class="font-weight-bold" href="{{ route('vendor.trip.details', ['id' => $exp->trip_id]) }}">#{{ $exp->trip_id }}</a>
                                            @else
                                                <span class="badge badge-soft-danger">{{ translate('messages.invalid_trip_data') }}</span>
                                            @endif
                                        @elseif ($is_service)
                                            @if ($exp->service_booking_id)
                                                <a class="font-weight-bold" href="{{ route('vendor.service.booking.details', ['booking' => $exp->service_booking_id]) }}">#{{ $exp->service_booking_id }}</a>
                                            @else
                                                <span class="badge badge-soft-danger">{{ translate('messages.invalid_booking_data') }}</span>
                                            @endif
                                        @else
                                            @if ($exp->order_id)
                                                <a class="font-weight-bold" href="{{ route('vendor.order.details', ['id' => $exp->order_id]) }}">#{{ $exp->order_id }}</a>
                                            @else
                                                <span class="badge badge-soft-danger">{{ translate('messages.Invalid order data') }}</span>
                                            @endif
                                        @endif
                                    </td>
                                    <td>
                                        <span class="table-when">
                                            <span class="table-when__day">{{ $row['date'] }}</span>
                                            <span class="table-when__ago text-uppercase">{{ $row['time'] }}</span>
                                        </span>
                                    </td>
                                    <td>{{ $row['type_label'] }}</td>
                                    <td>
                                        @if ($row['customer_invalid'])
                                            <span class="badge badge-soft-danger">{{ translate('messages.Invalid customer data') }}</span>
                                        @else
                                            <span class="d-block text--title">{{ $row['customer_name'] }}</span>
                                            @if ($row['customer_phone'])
                                                <a class="d-block fs-12 text-muted" href="tel:{{ $row['customer_phone'] }}">{{ $row['customer_phone'] }}</a>
                                            @endif
                                        @endif
                                    </td>
                                    <td class="col--numeric">
                                        <span class="d-block text--title font-weight-bold">{{ $row['amount'] }}</span>
                                        @if ($row['order_amount'])
                                            <span class="d-block fs-12 text-muted">{{ translate('Order amount') }}: {{ $row['order_amount'] }}</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if (count($expense) === 0)
                    <div class="empty--data">
                        <img src="{{ asset('public/assets/admin/svg/illustrations/sorry.svg') }}" alt="">
                        @if (request('search'))
                            <h5>{{ translate('messages.No expense matches your search.') }}</h5>
                            <p class="text-muted font-size-sm">{{ translate('Try a different order ID, customer name or phone number.') }}</p>
                        @else
                            <h5>{{ translate('messages.No expense in this period.') }}</h5>
                            <p class="text-muted font-size-sm">{{ translate('Discounts you pay for will show up here.') }}</p>
                        @endif
                    </div>
                @else
                    <div class="page-area px-4 pb-3">
                        {!! $expense->withQueryString()->links() !!}
                    </div>
                @endif
            </div>
        </div>
    </div>

    <div id="datatableFilterSidebar" class="filter-drawer sidebar sidebar-bordered sidebar-box-shadow">
        <div class="card card-lg sidebar-card sidebar-footer-fixed">
            @include('partials._filter-drawer-head', [
                'fd_title' => translate('messages.Expense filter'),
            ])

            <form class="card-body sidebar-body sidebar-scrollbar" action="{{ route('vendor.report.expense-report') }}" method="GET" id="expense_filter_form" data-date-range>
                @if ($tab !== 'order')
                    <input type="hidden" name="tab" value="{{ $tab }}">
                @endif
                @if (request('search'))
                    <input type="hidden" name="search" value="{{ request('search') }}">
                @endif

                @if ($vendor_stores ?? null)
                    <small class="text-cap mb-3">{{ $tab === 'order' ? translate('Select store') : translate('Select provider') }}</small>
                    <div class="form-group">
                        <select name="store_id" class="form-control js-select2-custom">
                            <option value="">{{ $tab === 'order' ? translate('All my stores') : translate('All my providers') }}</option>
                            @foreach ($vendor_stores as $vendorStore)
                                <option value="{{ $vendorStore->id }}" @selected((string) request('store_id') === (string) $vendorStore->id)>{{ $vendorStore->name }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif

                <small class="text-cap mb-3">{{ translate('Date range') }}</small>
                <div class="form-group">
                    <select name="filter" id="expense_filter" class="form-control" data-date-range-select>
                        <option value="" @selected(!$filter || $filter === 'all_time')>{{ translate('All time') }}</option>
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
                            <a class="btn btn-block btn-white" href="{{ route('vendor.report.expense-report', array_filter(request()->only(['search', 'tab']))) }}">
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

@push('script')
@endpush

@push('script_2')
    <script src="{{asset('public/assets/admin')}}/js/view-pages/vendor/report.js"></script>
@endpush

