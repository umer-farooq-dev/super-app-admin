@extends('layouts.admin.app')

@section('title', translate('Transaction report'))

@push('css_or_js')
@endpush

@section('content')
    @php($day_wise_filters = array_filter(request()->only(['module_id', 'zone_id', 'store_id', 'filter', 'from', 'to']), fn ($value) => !in_array($value, [null, '', 'all', 'all_time'], true)))
    @php($day_wise_filter_count = count(array_diff_key($day_wise_filters, ['to' => true])))
    <div class="content container-fluid">

        <div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h1 class="page-header-title">
                    <span class="page-header-icon">
                        <img src="{{ asset('public/assets/admin/img/outline/report.svg') }}" alt="">
                    </span>
                    <span>
                        {{ translate('Transaction report') }}
                        @if ( $from && $to)
                        <span class="mb-0 h6 badge badge-soft-success ml-2"
                            id="itemCount">( {{ $from }} - {{ $to  }} )</span>
                            @endif
                    </span>
                </h1>
            </div>
            <a class="btn btn-sm btn-white min-height-40 filter-button-show" href="javascript:;"
               role="button" aria-expanded="false" aria-controls="datatableFilterSidebar">
                <i class="tio-filter-list mr-1"></i> {{ translate('messages.Filter') }}
                @if($day_wise_filter_count)
                    <span class="badge badge-success badge-pill ml-1">{{ $day_wise_filter_count }}</span>
                @endif
            </a>
        </div>
        @php($day_wise_cards = [
            ['label' => translate('Completed transaction'), 'hint' => translate('When the order is successfully delivered full order amount goes to this section.'), 'icon' => 'tio-checkmark-circle-outlined', 'tone' => 'teal', 'value' => $delivered],
            ['label' => translate('Refunded transaction'), 'hint' => translate('Refunded orders show the full amount here, excluding delivery fee and tips.'), 'icon' => 'tio-restore', 'tone' => 'red', 'value' => $canceled],
            ['label' => translate('Admin earning'), 'hint' => translate('Deducting the admin discount from the admin earning amount and goes to this section.'), 'icon' => 'tio-money-vs', 'tone' => 'blue', 'value' => $admin_earned],
            ['label' => translate('Store earning'), 'hint' => translate('The store earning from its orders, without the VAT/tax collected on them'), 'icon' => 'tio-shop-outlined', 'tone' => 'green', 'value' => $store_earned, 'note' => $store_tax_note],
            ['label' => translate('Deliveryman earning'), 'hint' => translate('Deducting the admin commission on the delivery fee, the delivery fee & tips amount goes to earning section.'), 'icon' => 'tio-bike', 'tone' => 'amber', 'value' => $deliveryman_earned],
        ])
        <div class="mdb-kpis mdb-kpis--fluid mb-20">
            @foreach ($day_wise_cards as $card)
                <div class="mdb-kpi mdb-tone--{{ $card['tone'] }}">
                    <span class="mdb-kpi__top">
                        <span class="mdb-kpi__icon"><i class="{{ $card['icon'] }}"></i></span>
                    </span>
                    <span class="mdb-kpi__label">
                        {{ $card['label'] }}
                        <i class="tio-info-outined" tabindex="0" data-toggle="tooltip" data-placement="top" title="{{ $card['hint'] }}"></i>
                    </span>
                    <span class="mdb-kpi__value">{{ \App\CentralLogics\Helpers::number_format_short($card['value']) }}</span>
                    @if (! empty($card['note']))
                        <span class="mdb-kpi__foot">{{ $card['note'] }}</span>
                    @endif
                </div>
            @endforeach
        </div>

        <div class="card">
            <div class="card-header border-0 py-2">
                <div class="search--button-wrapper">
                    <h3 class="card-title">
                        {{ translate('Order transactions') }} <span
                            class="badge badge-soft-secondary" id="countItems">{{ $order_transactions->total() }}</span>
                    </h3>
                    <form class="search-form">
                        @foreach($day_wise_filters as $name => $value)
                            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                        @endforeach
                        <div class="input--group input-group input-group-merge input-group-flush">
                            <input class="form-control" placeholder="{{ translate('Search by order ID') }}" value="{{ request()?->search ?? null}}" name="search">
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
                                href="{{ route('admin.transactions.report.day-wise-report-export', array_merge(request()->query(), ['type' => 'excel'])) }}">
                                <img class="avatar avatar-xss avatar-4by3 mr-2"
                                    src="{{ asset('public/assets/admin/svg/components/excel.svg') }}"
                                    alt="Image Description">
                                Excel
                            </a>
                            <a id="export-csv" class="dropdown-item"
                                href="{{ route('admin.transactions.report.day-wise-report-export', array_merge(request()->query(), ['type' => 'csv'])) }}">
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
                    <table id="datatable" class="table table-thead-bordered table-align-middle card-table table--sticky-actions">
                        <thead class="thead-light text-nowrap">
                            <tr>
                                <th class="border-0">{{ translate('SL') }}</th>
                                <th class="border-0">{{ translate('messages.Order ID') }}</th>
                                <th class="border-0">{{ translate('messages.Store') }}</th>
                                <th class="border-0">{{ translate('Customer name') }}</th>
                                <th class="border-0 min-w-120">{{ translate('messages.Total item amount') }}</th>
                                <th class="border-0">{{ translate('Item discount') }}</th>
                                <th class="border-0">{{ translate('Coupon discount') }}</th>
                                <th class="border-0">{{ translate('Referral discount') }}</th>
                                <th class="border-0">{{ translate('messages.Pro discount') }}</th>
                                <th class="border-0">{{ translate('Discounted amount') }}</th>
                                <th class="border-0">{{ translate('VAT/tax') }}</th>
                                <th class="border-0">{{ translate('Delivery charge') }}</th>
                                <th class="border-0">{{ translate('Delivery type') }}</th>
                                <th class="border-0">{{ translate('Order amount') }}</th>
                                <th class="border-0">{{ translate('Admin discount') }}</th>
                                <th class="border-0">{{ translate('messages.Store discount') }}</th>
                                <th class="border-0">{{ translate('Admin commission') }}</th>
                                <th class="border-0">{{ \App\CentralLogics\Helpers::additional_charge_label() }}</th>
                                <th class="border-0">{{ translate('Extra packaging amount') }}</th>
                                <th class="min-w-140 text-capitalize">{{ translate('Commision on delivery charge') }}</th>
                                <th class="min-w-140 text-capitalize">{{ translate('Admin net income') }}</th>
                                <th class="min-w-140 text-capitalize">{{ translate('Store net income') }}</th>
                                <th class="border-0 min-w-120">{{ translate('messages.Amount received by') }}</th>
                                <th class="border-top border-bottom text-capitalize">{{ translate('messages.Payment method') }}</th>
                                <th class="border-0">{{ translate('Payment status') }}</th>
                                <th class="border-0 text-center">{{ translate('messages.Action') }}</th>
                            </tr>
                        </thead>
                        <tbody id="set-rows">
                            @foreach ($order_transactions as $k => $ot)
                                <tr scope="row">
                                    <td>{{ $k + $order_transactions->firstItem() }}</td>
                                    <td><a
                                            href="{{ route('admin.order.details', $ot->order_id) }}">{{ $ot->order_id }}</a>
                                    </td>
                                    <td  class="text-capitalize">
                                        @if($ot->order?->store)
                                            {{Str::limit($ot->order?->store?->name,25,'...')}}
                                        @endif
                                    </td>
                                    <td class="white-space-nowrap">
                                        @php($delivery_address = $ot->order ? (is_array($ot->order->delivery_address) ? $ot->order->delivery_address : json_decode($ot->order->delivery_address, true)) : null)
                                        @if ($ot->order && $ot->order->customer)
                                            <a class="text-body text-capitalize"
                                                href="{{ route('admin.users.customer.view', [$ot->order['user_id']]) }}">
                                                <strong>{{ $ot->order->customer['f_name'] . ' ' . $ot->order->customer['l_name'] }}</strong>
                                                @if (!empty($delivery_address['contact_person_name']))
                                                    <div>{{ $delivery_address['contact_person_name'] }}</div>
                                                @endif
                                            </a>
                                        @elseif (!empty($delivery_address['contact_person_name']))
                                            <strong>{{ $delivery_address['contact_person_name'] }}</strong>
                                        @else
                                            <label class="badge badge-danger">{{ translate('messages.Invalid customer data') }}</label>
                                        @endif
                                    </td>
                                    <td class="white-space-nowrap">{{ \App\CentralLogics\Helpers::format_currency($ot->order['order_amount'] - $ot->additional_charge - $ot->order['dm_tips']-app(\App\Services\Order\OrderService::class)->adjustedFeeForOrder($ot->order)['adjusted']  - $ot['tax'] - $ot->order['extra_packaging_amount'] + $ot->order['coupon_discount_amount'] + $ot->order['store_discount_amount'] + $ot->order['ref_bonus_amount']  +$ot->order['flash_admin_discount_amount'] +$ot->order['flash_store_discount_amount'] + $ot->order['extra_discount_amount'] + ($ot->pro_discount ?? 0)) }}</td>

                                    @if ($ot->discount_type == 'flash_sale')
                                    <td class="white-space-nowrap">{{ \App\CentralLogics\Helpers::format_currency($ot->order['flash_admin_discount_amount'] +$ot->order['flash_store_discount_amount']) }}</td>
                                    @else
                                    <td class="white-space-nowrap">{{ \App\CentralLogics\Helpers::format_currency(($ot->order?->item_discount_total ?? 0)) }}</td>
                                    @endif

                                    <td class="white-space-nowrap">{{ \App\CentralLogics\Helpers::format_currency($ot->order['coupon_discount_amount']) }}</td>
                                    <td class="white-space-nowrap">{{ \App\CentralLogics\Helpers::format_currency($ot->order['ref_bonus_amount']) }}</td>
                                    <td class="white-space-nowrap">{{ \App\CentralLogics\Helpers::format_currency($ot->pro_discount ?? 0) }}</td>
                                    <td class="white-space-nowrap">  {{ \App\CentralLogics\Helpers::format_currency($ot->order['coupon_discount_amount'] + $ot->order['store_discount_amount']+$ot->order['flash_store_discount_amount']+$ot->order['flash_admin_discount_amount'] + $ot->order['ref_bonus_amount'] + $ot->order['extra_discount_amount'] + ($ot->pro_discount ?? 0) + ($ot->order?->delivery_type === 'slightly_delay' ? ($ot->order?->delivery_type_charge ?? 0) : 0)) }}</td>

                                    <td class="white-space-nowrap">{{ \App\CentralLogics\Helpers::format_currency($ot->tax) }}</td>
                                    <td class="white-space-nowrap">
                                        @php($pro_delivery_reduction = (float) ($ot->pro_delivery_discount ?? 0))
                                        {{ \App\CentralLogics\Helpers::format_currency($ot->delivery_charge + $pro_delivery_reduction) }}
                                        @if ($pro_delivery_reduction > 0)
                                            <small class="d-block text-muted">{{ translate('messages.Pro discount') }} - {{ \App\CentralLogics\Helpers::format_currency($pro_delivery_reduction) }}</small>
                                        @endif
                                    </td>
                                    <td class="white-space-nowrap text-capitalize">
                                        {{ \App\CentralLogics\Helpers::format_currency($ot->order?->delivery_type_charge ?? 0) }}
                                        <small class="d-block text-muted">{{ translate('messages.'.($ot->order?->delivery_type ?? 'standard')) }}</small>
                                    </td>
                                    <td class="white-space-nowrap">{{ \App\CentralLogics\Helpers::format_currency($ot->order_amount) }}</td>

                                    <td class="white-space-nowrap">{{ \App\CentralLogics\Helpers::format_currency($ot->admin_expense) }}</td>

                                    {{-- BOGO's give-away is deliberately out of this column. It reaches
                                         discount_amount_by_store because the vendor does bear it
                                         (OrderTransactionsTrait adds bogo_discount_amount to
                                         store_d_amount for every branch), but it is a free item rather
                                         than money off a priced line -- the customer was never billed
                                         for it -- so reporting it beside the rate-based discounts
                                         overstated what the store discounted. The free item's own
                                         variations and add-ons are already inside
                                         bogo_discount_amount: it is the sum of each free line's frozen
                                         `bogo_free_value`, which BogoOrderService keys on
                                         item + variation + add-ons, so the whole worth comes out. --}}
                                    <td class="white-space-nowrap">{{ \App\CentralLogics\Helpers::format_currency($ot->discount_amount_by_store + $ot->order['flash_store_discount_amount'] - ($ot->order['bogo_discount_amount'] ?? 0)) }}</td>

                                    <td class="white-space-nowrap">{{ \App\CentralLogics\Helpers::format_currency(app(\App\Services\Order\OrderTransactionService::class)->adminItemCommission($ot)) }}</td>

                                    <td class="white-space-nowrap">{{ \App\CentralLogics\Helpers::format_currency(($ot->additional_charge)) }}</td>
                                    <td class="white-space-nowrap">{{ \App\CentralLogics\Helpers::format_currency(($ot->extra_packaging_amount)) }}</td>
                                    <td class="white-space-nowrap">{{ \App\CentralLogics\Helpers::format_currency($ot->delivery_fee_comission) }}</td>
                                    <td class="white-space-nowrap">{{ \App\CentralLogics\Helpers::format_currency(app(\App\Services\Order\OrderTransactionService::class)->adminNetIncome($ot)) }}</td>

                                    <td class="white-space-nowrap">{{ \App\CentralLogics\Helpers::format_currency($ot->store_amount - ($ot?->order?->order_type == 'parcel' ? 0: $ot->tax)) }}</td>
                                    @if ($ot->received_by == 'admin')
                                        <td class="text-capitalize white-space-nowrap">{{ translate('messages.admin') }}</td>
                                    @elseif ($ot->received_by == 'deliveryman')
                                        <td class="text-capitalize white-space-nowrap">
                                            <div>{{ translate('Deliveryman') }}</div>
                                            <div class="text-right mw--85px">
                                                @if (isset($ot->delivery_man) && $ot->delivery_man->earning == 1)
                                                <span class="badge badge-soft-primary">
                                                    {{translate('Freelancer')}}
                                                </span>
                                                @elseif (isset($ot->delivery_man) && $ot->delivery_man->earning == 0 && $ot->delivery_man->type == 'restaurant_wise')
                                                <span class="badge badge-soft-warning">
                                                    {{translate('messages.Restaurant')}}
                                                </span>
                                                @elseif (isset($ot->delivery_man) && $ot->delivery_man->earning == 0 && $ot->delivery_man->type == 'zone_wise')
                                                <span class="badge badge-soft-success">
                                                    {{translate('messages.admin')}}
                                                    </span>
                                                @endif
                                            </div>
                                        </td>
                                    @elseif ($ot->received_by == 'store')
                                        <td class="text-capitalize white-space-nowrap">{{ translate('messages.Store') }}</td>
                                    @endif
                                    <td class="mw--85px text-capitalize min-w-120 ">
                                            {{ payment_method_label($ot->order['payment_method']) }}
                                    </td>
                                    <td class="text-capitalize white-space-nowrap">
                                        @if ($ot->status)
                                        <span class="badge badge-soft-danger">
                                            {{translate('Refunded')}}
                                          </span>
                                        @else
                                        <span class="badge badge-soft-success">
                                            {{translate('messages.Completed')}}
                                          </span>
                                        @endif
                                    </td>

                                    <td>
                                        <div class="btn--container justify-content-center">
                                            <a class="btn btn-outline-success square-btn btn-sm mr-1 action-btn"  href="{{route('admin.report.generate-statement',[$ot['id']])}}">
                                                <i class="tio-download-to"></i>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            @if (count($order_transactions) !== 0)
                <hr>
            @endif
            <div class="page-area px-3">
                {!! $order_transactions->links() !!}
            </div>
            @if (count($order_transactions) === 0)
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
                'fd_title' => translate('Transaction filter'),
            ])

            <form class="card-body sidebar-body sidebar-scrollbar" method="get" id="day_wise_filter_form">
                @if(request('search'))
                    <input type="hidden" name="search" value="{{ request('search') }}">
                @endif

                <small class="text-cap mb-3">{{ translate('Module') }}</small>
                <select name="module_id" id="day_wise_module" class="form-control js-select2-custom">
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
                <select name="store_id" data-placeholder="{{ translate('Select store') }}" class="js-data-example-ajax form-control">
                    @if (isset($store))
                        <option value="{{ $store->id }}" data-verified="{{ (int) $store->verified_seller }}" selected>{{ $store->name }}</option>
                    @else
                        <option value="all" selected>{{ translate('All stores') }}</option>
                    @endif
                </select>

                <hr class="my-4">

                <small class="text-cap mb-3">{{ translate('Duration') }}</small>
                <select name="filter" id="day_wise_duration" class="form-control js-select2-custom">
                    <option value="all_time" {{ $filter == 'all_time' ? 'selected' : '' }}>{{ translate('All time') }}</option>
                    <option value="this_year" {{ $filter == 'this_year' ? 'selected' : '' }}>{{ translate('This year') }}</option>
                    <option value="previous_year" {{ $filter == 'previous_year' ? 'selected' : '' }}>{{ translate('Previous year') }}</option>
                    <option value="this_month" {{ $filter == 'this_month' ? 'selected' : '' }}>{{ translate('This month') }}</option>
                    <option value="this_week" {{ $filter == 'this_week' ? 'selected' : '' }}>{{ translate('This week') }}</option>
                    <option value="custom" {{ $filter == 'custom' ? 'selected' : '' }}>{{ translate('Custom') }}</option>
                </select>

                <div class="fd-daterange mt-3 {{ $filter == 'custom' ? '' : 'd-none' }}" id="day_wise_custom_range">
                    <div class="fd-daterange__field">
                        <label class="fd-sublabel" for="from_date">{{ translate('From') }}</label>
                        <input type="date" name="from" id="from_date" class="form-control" value="{{ $from ?? '' }}" {{ $filter == 'custom' ? 'required' : 'disabled' }}>
                    </div>
                    <div class="fd-daterange__field">
                        <label class="fd-sublabel" for="to_date">{{ translate('To') }}</label>
                        <input type="date" name="to" id="to_date" class="form-control" value="{{ $to ?? '' }}" {{ $filter == 'custom' ? 'required' : 'disabled' }}>
                    </div>
                </div>

                <div class="card-footer sidebar-footer">
                    <div class="row gx-2">
                        <div class="col">
                            <a class="btn btn-block btn-white" href="{{ request()->fullUrlWithoutQuery(['module_id', 'zone_id', 'store_id', 'filter', 'from', 'to', 'page']) }}">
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
        $(function() {
            $('.js-data-example-ajax').select2({
                ajax: {
                    url: '{{ route('admin.store.get-stores') }}',
                    data: function(params) {
                        let zoneId = $('#zone').val();
                        let moduleId = $('#day_wise_module').val();
                        let query = {
                            q: params.term,
                            page: params.page
                        };
                        if ($.isNumeric(zoneId)) {
                            query.zone_ids = [zoneId];
                        }
                        if (moduleId) {
                            query.module_id = moduleId;
                        }
                        return query;
                    },
                    processResults: function(data) {
                        return {
                            results: data
                        };
                    }
                }
            });

            $('#zone, #day_wise_module').on('change', function() {
                $('.js-data-example-ajax').val('all').trigger('change');
            });

            $('#day_wise_duration').on('change', function() {
                let custom = $(this).val() === 'custom';
                $('#day_wise_custom_range').toggleClass('d-none', !custom).find('input').prop('disabled', !custom).prop('required', custom);
            });
        });
    </script>
@endpush
