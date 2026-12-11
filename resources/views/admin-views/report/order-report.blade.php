@extends('layouts.admin.app')

@section('title', translate('Order report'))

@push('css_or_js')
@endpush

@section('content')
    @php
        $report_filters = array_filter(request()->only(['module_id', 'zone_id', 'store_id', 'customer_id', 'filter', 'from', 'to']), fn ($value) => !in_array($value, [null, '', 'all', 'all_time'], true));
        $report_filter_count = count(array_diff_key($report_filters, ['to' => true]));
        $delivery_type_labels = [
            'standard' => translate('messages.standard'),
            'express' => translate('messages.express'),
            'scheduled' => translate('messages.scheduled'),
        ];
    @endphp
    <div class="content container-fluid">
        <div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h1 class="page-header-title">
                    <span class="page-header-icon">
                        <img src="{{asset('/public/assets/admin/img/outline/report-search.svg')}}" alt="">
                    </span>
                    <span>{{ translate('Order report') }}</span>
                </h1>
            </div>
            <a class="btn btn-sm btn-white min-height-40 filter-button-show" href="javascript:;"
               role="button" aria-expanded="false" aria-controls="datatableFilterSidebar">
                <i class="tio-filter-list mr-1"></i> {{ translate('messages.Filter') }}
                @if($report_filter_count)
                    <span class="badge badge-success badge-pill ml-1">{{ $report_filter_count }}</span>
                @endif
            </a>
        </div>

        @include('admin-views.report.partials._report-stat-cards', [
            'total' => ['label' => translate('messages.Total orders'), 'value' => $orders->total()],
            'cards' => [
                ['label' => translate('messages.In progress orders'), 'hint' => translate('Including accepted and processing orders'), 'icon' => 'tio-time', 'tone' => 'blue', 'value' => $total_progress_count],
                ['label' => translate('On the way'), 'icon' => 'tio-bike', 'tone' => 'amber', 'value' => $total_on_the_way_count],
                ['label' => translate('messages.Delivered orders'), 'icon' => 'tio-checkmark-circle-outlined', 'tone' => 'green', 'value' => $total_delivered_count],
                ['label' => translate('Failed orders'), 'icon' => 'tio-warning-outlined', 'tone' => 'slate', 'value' => $total_failed_count],
                ['label' => translate('messages.Refunded orders'), 'icon' => 'tio-restore', 'tone' => 'orange', 'value' => $total_refunded_count],
                ['label' => translate('messages.Canceled orders'), 'icon' => 'tio-clear-circle-outlined', 'tone' => 'red', 'value' => $total_canceled_count],
            ],
        ])

        <div class="card">
            <div class="card-header border-0 py-2">
                <div class="search--button-wrapper">
                    <h3 class="card-title">
                        {{ translate('messages.Total orders') }} <span
                            class="badge badge-soft-secondary" id="countItems">{{ $orders->total() }}</span>
                    </h3>
                    <form class="search-form">
                        @foreach($report_filters as $name => $value)
                            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                        @endforeach
                        <div class="input--group input-group input-group-merge input-group-flush">
                            <input name="search" type="search" class="form-control" value="{{request()->query('search')}}" placeholder="{{ translate('Search by order ID') }}">
                            <button type="submit" class="btn btn--secondary"><i class="tio-search"></i></button>
                        </div>
                    </form>
                    @if(request()->input('search'))
                        <a class="btn btn--primary ml-2" href="{{ request()->fullUrlWithoutQuery(['search', 'page']) }}"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</a>
                    @endif
                    <div class="hs-unfold ml-3">
                        <a class="js-hs-unfold-invoker btn btn-sm btn-white dropdown-toggle min-height-40"
                            href="javascript:;"
                            data-hs-unfold-options="{
                                &quot;target&quot;: &quot;#usersExportDropdown&quot;,
                                &quot;type&quot;: &quot;css-animation&quot;
                            }"
                            data-hs-unfold-target="#usersExportDropdown" data-hs-unfold-invoker="">
                            <i class="tio-download-to mr-1"></i> {{ translate('Export') }}
                        </a>

                        <div id="usersExportDropdown"
                            class="hs-unfold-content dropdown-unfold dropdown-menu dropdown-menu-sm-right hs-unfold-content-initialized hs-unfold-css-animation animated hs-unfold-reverse-y hs-unfold-hidden">

                            <span class="dropdown-header">{{ translate('Download options') }}</span>
                            <a id="export-excel" class="dropdown-item"
                                href="{{ route('admin.transactions.report.order-report-export', array_merge(request()->query(), ['type' => 'excel'])) }}">
                                <img class="avatar avatar-xss avatar-4by3 mr-2"
                                    src="{{ asset('public/assets/admin/svg/components/excel.svg') }}"
                                    alt="Image Description">
                                Excel
                            </a>
                            <a id="export-csv" class="dropdown-item"
                                href="{{ route('admin.transactions.report.order-report-export', array_merge(request()->query(), ['type' => 'csv'])) }}">
                                <img class="avatar avatar-xss avatar-4by3 mr-2"
                                    src="{{ asset('public/assets/admin/svg/components/placeholder-csv-format.svg') }}"
                                    alt="Image Description">
                                CSV
                            </a>

                        </div>
                    </div>
                </div>
            </div>

            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-borderless middle-align __txt-14px table--sticky-actions">
                        <thead class="thead-light white--space-false">
                            <tr>
                                <th class="border-top border-bottom">{{ translate('messages.Order ID') }}</th>
                                <th class="border-top border-bottom">{{ translate('messages.Store') }}</th>
                                <th class="border-top border-bottom">{{ translate('Customer name') }}</th>
                                <th class="border-top border-bottom">{{ translate('messages.Total item amount') }}</th>
                                <th class="border-top border-bottom">{{ translate('Item discount') }}</th>
                                <th class="border-top border-bottom">{{ translate('Coupon discount') }}</th>
                                <th class="border-top border-bottom">{{ translate('Referral discount') }}</th>
                                <th class="border-top border-bottom">{{ translate('messages.Pro discount') }}</th>
                                <th class="border-top border-bottom">{{ translate('Discounted amount') }}</th>
                                <th class="border-top border-bottom text-center">{{ translate('messages.tax') }}</th>
                                <th class="border-top border-bottom text-center">{{ translate('Delivery charge') }}</th>
                                <th class="border-top border-bottom text-center">{{ translate('Delivery type') }}</th>
                                <th class="border-top border-bottom text-center">{{ \App\CentralLogics\Helpers::additional_charge_label() }}</th>
                                <th class="border-top border-bottom text-center">{{ translate('Extra packaging amount') }}</th>
                                <th class="border-top border-bottom">{{ translate('Order amount') }}</th>
                                <th class="border-top border-bottom">{{ translate('messages.Amount received by') }}</th>
                                <th class="border-top border-bottom">{{ translate('messages.Payment method') }}</th>
                                <th class="border-top border-bottom">{{ translate('Order status') }}</th>
                                <th class="border-top border-bottom text-center">{{ translate('messages.Action') }}
                                </th>
                            </tr>
                        </thead>
                        <tbody id="set-rows">
                            @foreach ($orders as $order)
                                <tr class="status-{{ $order['order_status'] }} class-all">
                                    <td class="table-column-pl-0">
                                        <a
                                            href="{{ route('admin.order.details', ['id' => $order['id'],'module_id'=>$order['module_id']]) }}">{{ $order['display_id'] ?? $order['id'] }}</a>
                                    </td>
                                    <td  class="text-capitalize">
                                        @if($order->store)
                                            {{Str::limit($order->store->name,25,'...')}}
                                        @else
                                            <label class="badge badge-danger">{{ translate('messages.invalid') }}</label>
                                        @endif
                                    </td>
                                    <td>
                                        @if($order->is_guest)
                                        @php($customer_details = json_decode($order['delivery_address'],true))
                                        <strong>{{$customer_details['contact_person_name']}}</strong>
                                        <div>{{$customer_details['contact_person_number']}}</div>

                                        @elseif ($order->customer)
                                        <a class="text-body text-capitalize"
                                            href="{{ route('admin.users.customer.view', [$order['user_id']]) }}">
                                            <strong>{{ $order->customer['f_name'] . ' ' . $order->customer['l_name'] }}</strong>
                                        </a>
                                        @else
                                            <label class="badge badge-danger">{{ translate('messages.Invalid customer data') }}</label>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="text-right mw--85px">
                                            <div>
                                                {{ \App\CentralLogics\Helpers::number_format_short($order['order_amount'] - $order->additional_charge - $order['dm_tips']-$order['total_tax_amount']-app(\App\Services\Order\OrderService::class)->adjustedFeeForOrder($order)['adjusted']+$order['coupon_discount_amount'] + $order['store_discount_amount'] + $order['ref_bonus_amount'] - $order['extra_packaging_amount'] +$order['flash_admin_discount_amount'] +$order['flash_store_discount_amount'] + $order['extra_discount_amount'] + ($order->orderProDiscount?->amount_saved ?? 0) ) }}
                                            </div>
                                            @if ($order->payment_status == 'paid')
                                                <strong class="text-success">
                                                    {{ translate('messages.paid') }}
                                                </strong>
                                            @else
                                                <strong class="text-danger">
                                                    {{ translate('messages.unpaid') }}
                                                </strong>
                                            @endif
                                        </div>
                                    </td>
                                    <td class="text-center mw--85px">
                                        @if ($order->discount_type == 'flash_sale')
                                        {{ \App\CentralLogics\Helpers::number_format_short($order['flash_admin_discount_amount'] +$order['flash_store_discount_amount'] ) }}
                                    @else
                                        {{ \App\CentralLogics\Helpers::number_format_short(($order->item_discount_total ?? 0) ) }}
                                    @endif
                                    </td>
                                    <td class="text-center mw--85px">
                                        {{ \App\CentralLogics\Helpers::number_format_short($order['coupon_discount_amount']) }}
                                    </td>
                                    <td class="text-center mw--85px">
                                        {{ \App\CentralLogics\Helpers::number_format_short($order['ref_bonus_amount']) }}
                                    </td>
                                    <td class="text-center mw--85px">
                                        {{ \App\CentralLogics\Helpers::number_format_short($order->orderProDiscount?->amount_saved ?? 0) }}
                                    </td>
                                    <td class="text-center mw--85px">
                                        {{ \App\CentralLogics\Helpers::number_format_short($order['coupon_discount_amount'] + $order['store_discount_amount'] + $order['ref_bonus_amount'] + $order['extra_discount_amount'] + ($order->orderProDiscount?->amount_saved ?? 0))  }}
                                    </td>
                                    <td class="text-center mw--85px white-space-nowrap">
                                        {{ \App\CentralLogics\Helpers::number_format_short($order['total_tax_amount']) }}
                                    </td>
                                    <td class="text-center mw--85px">
                                        {{ \App\CentralLogics\Helpers::number_format_short(app(\App\Services\Order\OrderService::class)->proDeliveryBreakdown($order)['original_fee']) }}
                                    </td>
                                    <td class="text-center mw--85px text-capitalize">
                                        {{ \App\CentralLogics\Helpers::number_format_short($order->delivery_type_charge ?? 0) }}
                                        <small class="d-block text-muted">{{ $delivery_type_labels[$order->delivery_type ?? 'standard'] ?? ucfirst($order->delivery_type) }}</small>
                                    </td>
                                    <td class="text-center mw--85px">
                                        {{ \App\CentralLogics\Helpers::number_format_short($order['additional_charge']) }}
                                    </td>
                                    <td class="text-center mw--85px">
                                        {{ \App\CentralLogics\Helpers::number_format_short($order['extra_packaging_amount']) }}
                                    </td>
                                    <td>
                                        <div class="text-right mw--85px">
                                            <div>
                                                {{ \App\CentralLogics\Helpers::number_format_short($order['order_amount']) }}
                                            </div>
                                            @if ($order->payment_status == 'paid')
                                                <strong class="text-success">
                                                    {{ translate('messages.paid') }}
                                                </strong>
                                            @else
                                                <strong class="text-danger">
                                                    {{ translate('messages.unpaid') }}
                                                </strong>
                                            @endif
                                        </div>
                                    </td>
                                    <td class="text-center mw--85px text-capitalize">
                                        {{isset($order->transaction) ? $order->transaction->received_by : translate('messages.Not received yet')}}
                                    </td>
                                    <td class="text-center mw--85px text-capitalize">
                                            {{ payment_method_label($order['payment_method']) }}
                                    </td>
                                    <td class="text-center mw--85px text-capitalize">
                                        @include('admin-views.report.partials._order-status-badge', ['status' => $order['order_status']])

                                    </td>


                                    <td>
                                        <div class="btn--container justify-content-center">
                                            <a class="ml-2 btn btn-sm action-btn action-btn--view"
                                                href="{{ route('admin.order.details', ['id' => $order['id'],'module_id'=>$order['module_id']]) }}">
                                                <i class="tio-visible-outlined"></i>
                                            </a>
                                            <a class="ml-2 btn btn-sm btn--primary btn-outline-primary action-btn"
                                                href="{{ route('admin.order.generate-invoice', ['id' => $order['id']]) }}">
                                                <i class="tio-print"></i>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>


            </div>
            @if (count($orders) !== 0)
                <hr>
            @endif
            <div class="page-area">
                {!! $orders->links() !!}
            </div>
            @if (count($orders) === 0)
                <div class="empty--data">
                    <img src="{{ asset('/public/assets/admin/svg/illustrations/sorry.svg') }}" alt="public">
                    <h5>
                        {{ translate('No data found') }}
                    </h5>
                </div>
            @endif
        </div>
    </div>

    <div id="datatableFilterSidebar" class="filter-drawer sidebar sidebar-bordered sidebar-box-shadow">
        <div class="card card-lg sidebar-card sidebar-footer-fixed">
            @include('partials._filter-drawer-head', [
                'fd_title' => translate('Order filter'),
            ])

            <form class="card-body sidebar-body sidebar-scrollbar" method="get" id="report_filter_form">
                @if(request('search'))
                    <input type="hidden" name="search" value="{{ request('search') }}">
                @endif

                <small class="text-cap mb-3">{{ translate('Module') }}</small>
                <select name="module_id" id="report_module" class="form-control js-select2-custom">
                    <option value="" {{ !request('module_id') ? 'selected' : '' }}>{{ translate('All modules') }}</option>
                    @foreach (\App\CentralLogics\Helpers::modules_list()->whereNotIn('module_type', ['rental', 'ride-share', 'service'])->where('module_type', '!=', 'parcel') as $module)
                        <option value="{{ $module->id }}" {{ request('module_id') == $module->id ? 'selected' : '' }}>{{ $module['module_name'] }}</option>
                    @endforeach
                </select>

                <hr class="my-4">

                <small class="text-cap mb-3">{{ translate('Zone') }}</small>
                <select name="zone_id" id="zone" class="form-control js-select2-custom">
                    <option value="all">{{ translate('All zones') }}</option>
                    @foreach (\App\CentralLogics\Helpers::zones_dropdown() as $z)
                        <option value="{{ $z['id'] }}" {{ isset($zone) && $zone->id == $z['id'] ? 'selected' : '' }}>{{ $z['name'] }}</option>
                    @endforeach
                </select>

                <hr class="my-4">

                <small class="text-cap mb-3">{{ translate('Store') }}</small>
                <select name="store_id" id="report_store" data-get-url="{{ route('admin.store.get-stores') }}" data-placeholder="{{ translate('Select store') }}" class="form-control">
                    @if (isset($store))
                        <option value="{{ $store->id }}" data-verified="{{ (int) $store->verified_seller }}" selected>{{ $store->name }}</option>
                    @else
                        <option value="all" selected>{{ translate('All stores') }}</option>
                    @endif
                </select>

                <hr class="my-4">

                <small class="text-cap mb-3">{{ translate('Customer') }}</small>
                <select name="customer_id" id="report_customer" data-get-url="{{ route('admin.users.customer.select-list') }}" data-placeholder="{{ translate('Select customer') }}" class="form-control">
                    @if (isset($customer))
                        <option value="{{ $customer->id }}" selected>{{ $customer->f_name . ' ' . $customer->l_name }}</option>
                    @else
                        <option value="all" selected>{{ translate('All customers') }}</option>
                    @endif
                </select>

                <hr class="my-4">

                <small class="text-cap mb-3">{{ translate('Duration') }}</small>
                <select name="filter" id="report_duration" class="form-control js-select2-custom">
                    <option value="all_time" {{ $filter == 'all_time' ? 'selected' : '' }}>{{ translate('All time') }}</option>
                    <option value="this_year" {{ $filter == 'this_year' ? 'selected' : '' }}>{{ translate('This year') }}</option>
                    <option value="previous_year" {{ $filter == 'previous_year' ? 'selected' : '' }}>{{ translate('Previous year') }}</option>
                    <option value="this_month" {{ $filter == 'this_month' ? 'selected' : '' }}>{{ translate('This month') }}</option>
                    <option value="this_week" {{ $filter == 'this_week' ? 'selected' : '' }}>{{ translate('This week') }}</option>
                    <option value="custom" {{ $filter == 'custom' ? 'selected' : '' }}>{{ translate('Custom') }}</option>
                </select>

                <div class="fd-daterange mt-3 {{ $filter == 'custom' ? '' : 'd-none' }}" id="report_custom_range">
                    <div class="fd-daterange__field">
                        <label class="fd-sublabel" for="from_date">{{ translate('From') }}</label>
                        <input type="date" name="from" id="from_date" class="form-control" value="{{ request('from') ?: session('from_date') }}" {{ $filter == 'custom' ? 'required' : 'disabled' }}>
                    </div>
                    <div class="fd-daterange__field">
                        <label class="fd-sublabel" for="to_date">{{ translate('To') }}</label>
                        <input type="date" name="to" id="to_date" class="form-control" value="{{ request('to') ?: session('to_date') }}" {{ $filter == 'custom' ? 'required' : 'disabled' }}>
                    </div>
                </div>

                <div class="card-footer sidebar-footer">
                    <div class="row gx-2">
                        <div class="col">
                            <a class="btn btn-block btn-white" href="{{ request()->fullUrlWithoutQuery(['module_id', 'zone_id', 'store_id', 'customer_id', 'filter', 'from', 'to', 'page']) }}">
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
@endpush

@push('script_2')
    <script src="{{ asset('public/assets/admin') }}/vendor/chart.js/dist/Chart.min.js"></script>
    <script src="{{ asset('public/assets/admin') }}/vendor/chartjs-chart-matrix/dist/chartjs-chart-matrix.min.js">
    </script>
    <script src="{{ asset('public/assets/admin') }}/js/hs.chartjs-matrix.js"></script>
    <script src="{{ asset('public/assets/admin') }}/js/view-pages/admin-reports.js"></script>

    <script>
        "use strict";
        $(function () {
            const scope = function () {
                const query = {};
                const zoneId = $('#zone').val();
                const moduleId = $('#report_module').val();
                if ($.isNumeric(zoneId)) {
                    query.zone_ids = [zoneId];
                }
                if (moduleId) {
                    query.module_id = moduleId;
                }
                return query;
            };

            const picker = function ($select, extra) {
                if (!$select.length) {
                    return;
                }
                $select.select2({
                    ajax: {
                        url: $select.data('get-url'),
                        data: function (params) {
                            return $.extend({ q: params.term, page: params.page }, scope(), extra ? extra() : {});
                        },
                        processResults: function (data) {
                            return { results: data };
                        }
                    }
                });
            };

            picker($('#report_store'));
            picker($('#report_customer'), function () {
                const storeId = $('#report_store').val();
                return $.isNumeric(storeId) ? { store_id: storeId } : {};
            });

            $('#zone, #report_module').on('change', function () {
                $('#report_store').val('all').trigger('change');
            });

            $('#report_duration').on('change', function () {
                const custom = $(this).val() === 'custom';
                $('#report_custom_range').toggleClass('d-none', !custom).find('input').prop('disabled', !custom).prop('required', custom);
            });
        });
    </script>
@endpush

