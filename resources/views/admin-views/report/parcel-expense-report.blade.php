@extends('layouts.admin.app')

@section('title', translate('Parcel expense report'))

@push('css_or_js')
@endpush

@section('content')
    @php
        $expense_filters = array_filter(request()->only(['module_id', 'zone_id', 'customer_id', 'type', 'filter', 'from', 'to']), fn ($value) => !in_array($value, [null, '', 'all', 'all_time'], true));
        $expense_filter_count = count(array_diff_key($expense_filters, ['to' => true]));
        $parcelTypes = [
            'CashBack'                 => 'messages.CashBack',
            'coupon_discount'          => 'messages.Coupon discount',
            'free_delivery'            => 'messages.Free delivery',
            'pro_free_delivery'        => 'messages.pro_free_delivery',
            'pro_partial_free_delivery'=> 'messages.pro_partial_free_delivery',
            'referral_discount'        => 'messages.Referral discount',
        ];
    @endphp
    <div class="content container-fluid">
        <div class="page-header">
            <h1 class="page-header-title">
                <span class="page-header-icon">
                    <img src="{{ asset('public/assets/admin/img/outline/report.svg') }}" alt="">
                </span>
                <span>
                    {{ translate('Parcel expense report') }}
                </span>
            </h1>
        </div>


        <div class="card">
            <div class="card-header border-0 py-2">
                <div class="search--button-wrapper">
                    <h3 class="card-title d-flex align-items-center gap-2">
                        {{ translate('messages.Expense lists') }}
                        <span class="badge badge-soft-secondary" id="countItems">{{ $expense->total() }}</span>
                    </h3>
                    <form class="search-form theme-style">
                        @foreach($expense_filters as $name => $value)
                            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                        @endforeach
                        <div class="input--group input-group input-group-merge input-group-flush">
                            <input name="search" type="search" value="{{ request()?->search ?? null}}" class="form-control" placeholder="{{ translate('Search by order ID') }}">
                            <button type="submit" class="btn btn--secondary"><i class="tio-search"></i></button>
                        </div>
                    </form>
                    @if(request()->input('search'))
                        <a class="btn btn--primary ml-2" href="{{ request()->fullUrlWithoutQuery(['search', 'page']) }}"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</a>
                    @endif
                    <div class="hs-unfold ml-3">
                        <a class="btn btn-sm btn-white min-height-40 filter-button-show" href="javascript:;"
                           role="button" aria-expanded="false" aria-controls="datatableFilterSidebar">
                            <i class="tio-filter-list mr-1"></i> {{ translate('messages.Filter') }}
                            @if($expense_filter_count)
                                <span class="badge badge-success badge-pill ml-1">{{ $expense_filter_count }}</span>
                            @endif
                        </a>
                    </div>
                    <div class="hs-unfold ml-3">
                        <a class="js-hs-unfold-invoker btn btn-sm btn-white dropdown-toggle min-height-40"
                            href="javascript:;"
                            data-hs-unfold-options="{ &quot;target&quot;: &quot;#usersExportDropdown&quot;, &quot;type&quot;: &quot;css-animation&quot; }"
                            data-hs-unfold-target="#usersExportDropdown" data-hs-unfold-invoker="">
                            <i class="tio-download-to mr-1"></i> {{ translate('Export') }}
                        </a>
                        <div id="usersExportDropdown"
                            class="hs-unfold-content dropdown-unfold dropdown-menu dropdown-menu-sm-right hs-unfold-content-initialized hs-unfold-css-animation animated hs-unfold-reverse-y hs-unfold-hidden">
                            <span class="dropdown-header">{{ translate('Download options') }}</span>
                            <a id="export-excel" class="dropdown-item" href="{{route('admin.transactions.report.parcel-expense-export', array_merge(request()->query(), ['export_type' => 'excel']))}}">
                                <img class="avatar avatar-xss avatar-4by3 mr-2" src="{{ asset('public/assets/admin') }}/svg/components/excel.svg" alt="Image Description">
                                Excel
                            </a>
                            <a id="export-csv" class="dropdown-item" href="{{route('admin.transactions.report.parcel-expense-export', array_merge(request()->query(), ['export_type' => 'csv']))}}">
                                <img class="avatar avatar-xss avatar-4by3 mr-2" src="{{ asset('public/assets/admin') }}/svg/components/placeholder-csv-format.svg" alt="Image Description">
                                CSV
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-borderless middle-align __txt-14px">
                        <thead class="thead-light white--space-false">
                            <tr>
                                <th class="border-0">{{translate('SL')}}</th>
                                <th class="border-0">{{translate('messages.Order ID')}}</th>
                                <th class="border-0">{{translate('Date & time')}}</th>
                                <th class="border-0">{{ translate('Expense type') }}</th>
                                <th class="text-center">{{ translate('Customer name') }}</th>
                                <th class="border-0 text-right pr-xl-5">
                                    <div class="pr-xl-5">{{translate('Expense amount')}}</div>
                                </th>
                            </tr>
                        </thead>
                        <tbody id="set-rows">
                            @foreach ($expense as $key => $exp)
                            <tr>
                                <td scope="row">{{$key+$expense->firstItem()}}</td>
                                <td>
                                    @if ($exp->order)
                                        <div>
                                            <a class="text-dark" href="{{ route('admin.transactions.parcel.order.details', $exp->order->id) }}">{{ $exp['order_id'] }}</a>
                                        </div>
                                    @else
                                        <label class="badge badge-primary">{{translate('Other expenses')}}</label>
                                    @endif
                                </td>
                                <td>{{date('Y-m-d '.config('timeformat'),strtotime($exp->created_at))}}</td>
                                <td><label>{{ucwords(translate("messages.{$exp['type']}"))}}</label></td>
                                <td class="text-center">
                                    @if($exp->order?->is_guest)
                                        @php($customer_details = json_decode($exp->order['delivery_address'],true))
                                        <strong>{{$customer_details['contact_person_name']}}</strong>
                                    @elseif($exp->order?->customer)
                                        {{$exp->order?->customer['f_name'].' '.$exp->order?->customer['l_name']}}
                                    @else
                                        <label class="badge badge-danger">{{translate('messages.Invalid customer data')}}</label>
                                    @endif
                                </td>
                                <td class="text-right pr-xl-5">
                                    <div class="pr-xl-5">{{\App\CentralLogics\Helpers::format_currency($exp['amount'])}}</div>
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if (count($expense) !== 0)
                    <hr>
                    <div class="page-area">
                        {!! $expense->withQueryString()->links() !!}
                    </div>
                @endif
                @if (count($expense) === 0)
                    <div class="empty--data">
                        <img src="{{ asset('/public/assets/admin/svg/illustrations/sorry.svg') }}" alt="public">
                        <h5>{{ translate('No data found') }}</h5>
                    </div>
                @endif
            </div>
        </div>
    </div>

    <div id="datatableFilterSidebar" class="filter-drawer sidebar sidebar-bordered sidebar-box-shadow">
        <div class="card card-lg sidebar-card sidebar-footer-fixed">
            @include('partials._filter-drawer-head', [
                'fd_title' => translate('Expense filter'),
            ])

            <form class="card-body sidebar-body sidebar-scrollbar" method="get" id="expense_filter_form">
                @if(request('search'))
                    <input type="hidden" name="search" value="{{ request('search') }}">
                @endif

                <small class="text-cap mb-3">{{ translate('Module') }}</small>
                <select id="expense_module" name="module_id" class="form-control js-select2-custom">
                    <option value="" {{ !request('module_id') ? 'selected' : '' }}>{{ translate('All modules') }}</option>
                    @foreach (\App\CentralLogics\Helpers::modules_list()->where('module_type', 'parcel')->where('status', 1) as $module)
                        <option value="{{ $module->id }}" {{ request('module_id') == $module->id ? 'selected' : '' }}>{{ $module['module_name'] }}</option>
                    @endforeach
                </select>

                <hr class="my-4">

                <small class="text-cap mb-3">{{ translate('Zone') }}</small>
                <select id="zone" name="zone_id" class="form-control js-select2-custom">
                    <option value="all">{{ translate('All zones') }}</option>
                    @foreach (\App\CentralLogics\Helpers::zones_dropdown() as $z)
                        <option value="{{ $z['id'] }}"
                            {{ isset($zone) && $zone->id == $z['id'] ? 'selected' : '' }}>
                            {{ $z['name'] }}
                        </option>
                    @endforeach
                </select>

                <hr class="my-4">

                <small class="text-cap mb-3">{{ translate('Customer') }}</small>
                <select id="expense_customer" name="customer_id" data-placeholder="{{ translate('Select customer') }}"
                    class="form-control">
                    @if (isset($customer))
                        <option value="{{ $customer->id }}" selected>{{ $customer->f_name . ' ' .$customer->l_name }}</option>
                    @else
                        <option value="all" selected>{{ translate('All customers') }}</option>
                    @endif
                </select>

                <hr class="my-4">

                <small class="text-cap mb-3">{{ translate('Type') }}</small>
                <select id="expense_type" class="form-control js-select2-custom" name="type">
                    <option value="all" {{ isset($type) && $type == 'all' ? 'selected' : '' }}>{{ translate('All type') }}</option>
                    @foreach ($parcelTypes as $value => $label)
                        <option value="{{ $value }}" {{ ($type ?? '') === $value ? 'selected' : '' }}>{{ translate($label) }}</option>
                    @endforeach
                </select>

                <hr class="my-4">

                <small class="text-cap mb-3">{{ translate('Duration') }}</small>
                <select name="filter" id="expense_duration" class="form-control js-select2-custom">
                    <option value="all_time" {{ $filter == 'all_time' ? 'selected' : '' }}>{{ translate('All time') }}</option>
                    <option value="this_year" {{ $filter == 'this_year' ? 'selected' : '' }}>{{ translate('This year') }}</option>
                    <option value="previous_year" {{ $filter == 'previous_year' ? 'selected' : '' }}>{{ translate('Previous year') }}</option>
                    <option value="this_month" {{ $filter == 'this_month' ? 'selected' : '' }}>{{ translate('This month') }}</option>
                    <option value="this_week" {{ $filter == 'this_week' ? 'selected' : '' }}>{{ translate('This week') }}</option>
                    <option value="custom" {{ $filter == 'custom' ? 'selected' : '' }}>{{ translate('Custom') }}</option>
                </select>

                <div class="fd-daterange mt-3 {{ $filter == 'custom' ? '' : 'd-none' }}" id="expense_custom_range">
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
                            <a class="btn btn-block btn-white" href="{{ request()->fullUrlWithoutQuery(['module_id', 'zone_id', 'customer_id', 'type', 'filter', 'from', 'to', 'page']) }}">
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
        $(function() {
            $('#expense_customer').select2({
                ajax: {
                    url: '{{ route('admin.users.customer.select-list') }}',
                    data: function(params) {
                        let query = { q: params.term, page: params.page };
                        let zoneId = $('#zone').val();
                        if ($.isNumeric(zoneId)) {
                            query.zone_ids = [zoneId];
                        }
                        return query;
                    },
                    processResults: function(data) {
                        return { results: data };
                    }
                }
            });

            $('#expense_duration').on('change', function() {
                let custom = $(this).val() === 'custom';
                $('#expense_custom_range').toggleClass('d-none', !custom).find('input').prop('disabled', !custom).prop('required', custom);
            });
        });
    </script>
@endpush
