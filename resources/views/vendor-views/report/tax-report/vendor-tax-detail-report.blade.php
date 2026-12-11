@extends('layouts.vendor.app')

@section('title', translate('Tax report'))

@section('vendor_tax_report')
    active
@endsection

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/view-pages/tax.css') }}">
@endpush

@section('content')
    <div class="content container-fluid txr">
        <div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h1 class="page-header-title">
                    <span class="page-header-icon">
                        <img src="{{ asset('public/assets/admin/img/outline/report.svg') }}" alt="">
                    </span>
                    <span>{{ translate('Tax report') }}</span>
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
            'route' => 'vendor.report.vendorTax',
        ])

        <div class="mdb-kpis mdb-kpis--three mb-20">
            @foreach ([
                ['label' => $report_labels['total_count'], 'icon' => 'tio-receipt-outlined', 'tone' => 'blue', 'value' => number_format($totalOrders)],
                ['label' => $report_labels['total_amount'], 'icon' => 'tio-money', 'tone' => 'green', 'value' => $kpi_order_amount],
                ['label' => translate('Total tax amount'), 'icon' => 'tio-dollar-outlined', 'tone' => 'violet', 'value' => $kpi_total_tax],
            ] as $card)
                <div class="mdb-kpi mdb-tone--{{ $card['tone'] }}">
                    <span class="mdb-kpi__top">
                        <span class="mdb-kpi__icon"><i class="{{ $card['icon'] }}"></i></span>
                    </span>
                    <span class="mdb-kpi__label">{{ $card['label'] }}</span>
                    <span class="mdb-kpi__value">{{ $card['value'] }}</span>
                </div>
            @endforeach
        </div>

        @if (count($taxSummary))
            <div class="mdb-status-group mb-20">
                <div class="mdb-status-group__label">{{ translate('messages.Tax by rate') }}</div>
                <div class="mdb-statuses">
                    @foreach ($taxSummary as $tax_row)
                        <div class="mdb-status mdb-tone--violet">
                            <span class="mdb-status__row">
                                <span class="mdb-status__icon"><i class="tio-dollar-outlined"></i></span>
                                <span class="mdb-status__label text-truncate" title="{{ $tax_row['tax_name'] }}">{{ $tax_row['tax_name'] }}</span>
                            </span>
                            <span class="mdb-status__amount">{{ $tax_row['total_tax_label'] }}</span>
                            <span class="mdb-status__row">
                                <span class="mdb-status__bar flex-grow-1"><span style="width: {{ $tax_row['share'] }}%"></span></span>
                                <span class="mdb-status__share">{{ $tax_row['share'] }}% {{ translate('Of total') }}</span>
                            </span>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        <div class="card">
            <div class="card-header border-0 py-2">
                <div class="search--button-wrapper">
                    @include('partials._table-head', [
                        'title' => $report_labels['records'],
                        'count' => $orders->total(),
                    ])
                    <form class="search-form min--260" action="{{ route('vendor.report.vendorTax') }}" method="get">
                        <input type="hidden" name="dates" value="{{ $dateRange }}" data-no-global-daterangepicker>
                        @if ($tab !== 'order')
                            <input type="hidden" name="tab" value="{{ $tab }}">
                        @endif
                        @if (request('store_id'))
                            <input type="hidden" name="store_id" value="{{ request('store_id') }}">
                        @endif
                        <div class="input-group input--group">
                            <input type="search" name="search" class="form-control h--40px"
                                   placeholder="{{ $report_labels['search'] }}"
                                   value="{{ request('search') }}" aria-label="{{ translate('messages.Search') }}">
                            <button type="submit" class="btn btn--secondary"><i class="tio-search"></i></button>
                        </div>
                    </form>
                    @include('admin-views.report.tax-report.partials._export-dropdown', [
                        'export_route' => 'vendor.report.vendorTaxExport',
                    ])
                </div>
            </div>

            <div class="card-body p-0">
                <div class="table-responsive datatable-custom">
                    <table class="table table-hover table-borderless table-thead-bordered table-nowrap table-align-middle card-table">
                        <thead class="thead-light">
                            <tr>
                                <th>{{ $report_labels['id'] }}</th>
                                <th>{{ $report_labels['date'] }}</th>
                                <th>{{ translate('Tax type') }}</th>
                                <th class="col--numeric">{{ $report_labels['amount'] }}</th>
                                <th>{{ translate('Tax amount') }}</th>
                                <th class="text-center">{{ translate('messages.Action') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($orders as $order)
                                <tr>
                                    <td>
                                        <a class="font-weight-bold" href="{{ $display[$order->id]['url'] }}">#{{ $order->id }}</a>
                                    </td>
                                    <td>
                                        <span class="table-when">
                                            <span class="table-when__day">{{ $display[$order->id]['date'] }}</span>
                                            <span class="table-when__ago text-uppercase">{{ $display[$order->id]['time'] }}</span>
                                        </span>
                                    </td>
                                    <td>{{ $display[$order->id]['tax_type_label'] }}</td>
                                    <td class="col--numeric">
                                        <span class="txr-amount">{{ $display[$order->id]['order_amount_label'] }}</span>
                                    </td>
                                    <td>
                                        <div class="txr-tax">
                                            <span class="txr-tax__total">{{ $display[$order->id]['tax_total_label'] }}</span>
                                            @foreach ($display[$order->id]['lines'] as $line)
                                                <div class="d-flex align-items-baseline gap-2 fs-12" title="{{ $line['on'] }} · {{ $line['name'] }}">
                                                    <span class="text-muted">{{ $line['basic'] ? $line['name'] : $line['on'] }}</span>
                                                    <span class="text--title font-weight-bold">{{ $line['amount'] }}</span>
                                                </div>
                                            @endforeach
                                        </div>
                                    </td>
                                    <td class="text-center">
                                        <a class="btn btn-sm mx-auto action-btn action-btn--view offcanvas-trigger" href="#0"
                                           data-target="#txr-order-drawer" data-tax-detail="{{ json_encode($display[$order->id]['detail']) }}"
                                           title="{{ translate('View details') }}">
                                            <i class="tio-visible-outlined"></i>
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($orders->isEmpty())
                    <div class="empty--data">
                        <img src="{{ asset('public/assets/admin/svg/illustrations/sorry.svg') }}" alt="">
                        <h5>{{ translate('messages.No tax found') }}</h5>
                        @if (request()->filled('search'))
                            <p>{{ translate('messages.Nothing matches this search. Try another order ID.') }}</p>
                        @else
                            <p>{{ translate('messages.No taxed orders fall inside this date range. Widen it and filter again.') }}</p>
                        @endif
                    </div>
                @endif
            </div>

            @if ($orders->isNotEmpty())
                <hr>
            @endif
            <div class="page-area">
                {!! $orders->links() !!}
            </div>
        </div>
    </div>

    <div id="txr-order-drawer" class="custom-offcanvas d-flex flex-column" role="dialog" aria-modal="true" aria-labelledby="txr-drawer-title">
        <div class="custom-offcanvas-header bg--secondary d-flex justify-content-between align-items-center px-3 py-3">
            <h3 class="mb-0" id="txr-drawer-title">{{ translate('Tax details') }}</h3>
            <button type="button" class="btn-close w-25px h-25px border rounded-circle d-center bg--secondary text-dark offcanvas-close fz-15px p-0"
                    aria-label="{{ translate('messages.Close') }}">&times;</button>
        </div>
        <div class="custom-offcanvas-body p-20 overflow-auto">
            <div class="bg--secondary rounded p-20">
                <div class="d-flex align-items-center flex-wrap gap-2 mb-2">
                    <h4 class="mb-0">{{ $report_labels['id'] }} <span data-detail="id"></span></h4>
                    <span class="badge" data-detail="order_status" data-detail-tone="order_tone"></span>
                </div>
                <div class="fz--14px title-clr mb-2">{{ translate('messages.Date') }}: <span data-detail="date"></span></div>
                <div class="d-flex align-items-center gap-2 fz--14px title-clr mb-20">
                    {{ translate('Payment status') }}: <span class="badge" data-detail="payment_status" data-detail-tone="payment_tone"></span>
                </div>
                <div class="border d-flex align-items-center bg-white-n justify-content-between rounded p-12 mb-20 fz--14px">
                    {{ $report_labels['amount'] }}
                    <span class="title-clr font-semibold" data-detail="order_amount"></span>
                </div>
                <div class="bg-white-n rounded p-12">
                    <div data-detail-lines></div>
                    <div class="d-flex align-items-center fz--14px border-top pt-2 justify-content-between">
                        {{ translate('Total tax amount') }}
                        <span class="title-clr font-semibold" data-detail="tax_total"></span>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div id="offcanvasOverlay" class="offcanvas-overlay"></div>

    <div id="datatableFilterSidebar" class="filter-drawer sidebar sidebar-bordered sidebar-box-shadow">
        <div class="card card-lg sidebar-card sidebar-footer-fixed">
            @include('partials._filter-drawer-head', [
                'fd_title' => translate('Tax filter'),
            ])

            <form class="card-body sidebar-body sidebar-scrollbar" action="{{ route('vendor.report.vendorTax') }}" method="get" id="txr-filter">
                @if ($tab !== 'order')
                    <input type="hidden" name="tab" value="{{ $tab }}">
                @endif
                @if (request()->filled('search'))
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
                <div class="position-relative">
                    <span class="tio-calendar icon-absolute-on-right"></span>
                    <input type="text" id="dates" name="dates" value="{{ $dateRange }}" class="form-control" autocomplete="off" readonly data-no-global-daterangepicker>
                </div>

                <div class="card-footer sidebar-footer">
                    <div class="row gx-2">
                        <div class="col">
                            <a class="btn btn-block btn-white" href="{{ route('vendor.report.vendorTax', array_filter(request()->only(['search', 'tab']))) }}">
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

@push('script_2')
    <script>
        "use strict";

        $(function () {
            const labels = @json($range_labels);
            const ranges = {};
            ranges[labels.today] = [moment(), moment()];
            ranges[labels.yesterday] = [moment().subtract(1, 'days'), moment().subtract(1, 'days')];
            ranges[labels.last_7_days] = [moment().subtract(6, 'days'), moment()];
            ranges[labels.last_30_days] = [moment().subtract(29, 'days'), moment()];
            ranges[labels.this_month] = [moment().startOf('month'), moment().endOf('month')];
            ranges[labels.last_month] = [moment().subtract(1, 'month').startOf('month'), moment().subtract(1, 'month').endOf('month')];

            $('#dates').daterangepicker({
                startDate: moment('{{ $startDate->format('Y-m-d') }}'),
                endDate: moment('{{ $endDate->format('Y-m-d') }}'),
                maxDate: moment(),
                opens: 'left',
                ranges: ranges,
                locale: {
                    format: 'MM/DD/YYYY',
                    customRangeLabel: labels.custom,
                    applyLabel: labels.apply,
                    cancelLabel: labels.cancel
                }
            });

            $(document).on('click', '[data-tax-detail]', function () {
                const detail = $(this).data('tax-detail');
                const $drawer = $('#txr-order-drawer');

                $drawer.find('[data-detail]').each(function () {
                    $(this).text(detail[$(this).data('detail')] ?? '');
                });
                $drawer.find('[data-detail-tone]').each(function () {
                    $(this).attr('class', 'badge badge-soft-' + detail[$(this).data('detail-tone')]);
                });

                const $lines = $drawer.find('[data-detail-lines]').empty();
                const groups = {};
                detail.lines.forEach(function (line) {
                    (groups[line.on] = groups[line.on] || []).push(line);
                });
                Object.keys(groups).forEach(function (on) {
                    $('<div class="fz-12px font-semibold text-muted mb-1"></div>').text(on).appendTo($lines);
                    groups[on].forEach(function (line) {
                        $('<div class="d-flex align-items-center justify-content-between gap-3 fz-12px mb-2"></div>')
                            .append($('<span></span>').text(line.name))
                            .append($('<span class="title-clr font-semibold"></span>').text(line.amount))
                            .appendTo($lines);
                    });
                });
            });
        });
    </script>
@endpush
