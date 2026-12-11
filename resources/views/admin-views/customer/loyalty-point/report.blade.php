@php use App\CentralLogics\Helpers; @endphp
@extends('layouts.admin.app')

@section('title',translate('messages.Customer loyalty point report'))

@push('css_or_js')

@endpush

@section('content')
    @php
        $loyalty_filters = array_filter(request()->only(['transaction_type', 'customer_id', 'filter', 'from', 'to']), fn ($value) => !in_array($value, [null, '', 'all', 'all_time'], true));
        $loyalty_filter_count = count(array_diff_key($loyalty_filters, ['to' => true]));
        $transaction_type_labels = [
            'order_place' => translate('Order placed'),
            'trip_booking' => translate('Trip booking'),
            'service_booking' => translate('Service booking'),
            'point_to_wallet' => translate('Converted to wallet'),
        ];
        $transaction_type_tones = [
            'order_place' => 'success',
            'trip_booking' => 'success',
            'service_booking' => 'success',
            'point_to_wallet' => 'info',
        ];
        $reference_routes = [
            'order_place' => ['admin.order.details', translate('Order')],
            'trip_booking' => ['admin.rental.trip.details', translate('Trip')],
            'service_booking' => ['admin.service.booking.details', translate('Booking')],
        ];
        $duration_labels = [
            'all_time' => translate('All time'),
            'this_year' => translate('This year'),
            'previous_year' => translate('Previous year'),
            'this_month' => translate('This month'),
            'this_week' => translate('This week'),
            'custom' => translate('Custom'),
        ];
        $selected_customer = request('customer_id') ? \App\Models\User::find(request('customer_id')) : null;
    @endphp
    <div class="content container-fluid">
        <div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h1 class="page-header-title">
                    <span class="page-header-icon">
                        <img src="{{asset('public/assets/admin/img/customer-loyalty.png')}}" alt="">
                    </span>
                    <span>
                         {{translate('messages.Customer loyalty point report')}}
                    </span>
                </h1>
            </div>
            <a class="btn btn-sm btn-white min-height-40 filter-button-show" href="javascript:;"
               role="button" aria-expanded="false" aria-controls="datatableFilterSidebar">
                <i class="tio-filter-list mr-1"></i> {{ translate('messages.Filter') }}
                @if($loyalty_filter_count)
                    <span class="badge badge-success badge-pill ml-1">{{ $loyalty_filter_count }}</span>
                @endif
            </a>
        </div>

        @php
            $credit = (int) ($data[0]->total_credit ?? 0);
            $debit = (int) ($data[0]->total_debit ?? 0);
            $balance = $credit - $debit;
            $customer_kpis = [
                [
                    'label' => translate('messages.Current Points in Wallet'),
                    'icon' => 'tio-star-outlined',
                    'tone' => 'amber',
                    'value' => number_format($balance),
                    'value_class' => $balance < 0 ? 'text-danger' : '',
                ],
                [
                    'label' => translate('messages.points Earned'),
                    'icon' => 'tio-add-circle-outlined',
                    'tone' => 'green',
                    'value' => number_format($credit),
                ],
                [
                    'label' => translate('messages.points Converted'),
                    'icon' => 'tio-swap-horizontal',
                    'tone' => 'violet',
                    'value' => number_format($debit),
                ],
            ];
        @endphp
        @include('admin-views.customer.partials._customer_kpis')

        <div class="card">
            <div class="card-header border-0">
                <h4 class="card-title">
                    <span>{{translate('messages.Transactions')}}</span>
                </h4>
                <div class="d-flex gap-2">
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
                           href="{{route('admin.users.customer.loyalty-point.export', array_merge(request()->query(), ['type' => 'excel']))}}">
                            <img class="avatar avatar-xss avatar-4by3 mr-2"
                                 src="{{ asset('public/assets/admin') }}/svg/components/excel.svg"
                                 alt="Image Description">
                            Excel
                        </a>
                        <a id="export-csv" class="dropdown-item"
                           href="{{route('admin.users.customer.loyalty-point.export', array_merge(request()->query(), ['type' => 'csv']))}}">
                            <img class="avatar avatar-xss avatar-4by3 mr-2"
                                 src="{{ asset('public/assets/admin') }}/svg/components/placeholder-csv-format.svg"
                                 alt="Image Description">
                            CSV
                        </a>
                    </div>
                </div>
                </div>
            </div>

            <div class="card-body p-0">
                <div class="table-responsive datatable-custom">
                    <table class="table table-borderless table-thead-bordered table-align-middle card-table table-nowrap">
                        <thead class="thead-light">
                        <tr>
                            <th class="border-0">{{ translate('Transaction') }}</th>
                            <th class="border-0">{{ translate('Customer') }}</th>
                            <th class="border-0">{{ translate('Type') }}</th>
                            <th class="border-0">{{ translate('Reference') }}</th>
                            <th class="border-0 col--numeric">{{ translate('Points') }}</th>
                            <th class="border-0 col--numeric">{{ translate('Balance') }}</th>
                            <th class="border-0">{{ translate('Date') }}</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach($transactions as $wt)
                            @php($points = $wt->credit > 0 ? $wt->credit : -$wt->debit)
                            @php($reference_route = $reference_routes[$wt->transaction_type] ?? null)
                            <tr>
                                <td>
                                    <span class="d-block text-title font-semibold" title="{{ $wt->transaction_id }}">#{{ Str::upper(Str::limit($wt->transaction_id, 8, '')) }}</span>
                                    <span class="d-block fs-12 text-muted">ID #{{ $wt->id }}</span>
                                </td>
                                <td>
                                    @if($wt->user)
                                        <a class="d-block text-title font-semibold text-hover-primary max-w-200px text-truncate" href="{{ route('admin.users.customer.view', ['user_id' => $wt->user_id]) }}" title="{{ $wt->user->f_name . ' ' . $wt->user->l_name }}">{{ $wt->user->f_name . ' ' . $wt->user->l_name }}</a>
                                        <span class="d-block fs-12 text-muted">{{ $wt->user->phone ?: $wt->user->email }}</span>
                                    @else
                                        <span class="d-block text-muted">{{ translate('No data found') }}</span>
                                        <span class="d-block fs-12 text-muted">ID #{{ $wt->user_id }}</span>
                                    @endif
                                </td>
                                <td>
                                    <span class="badge badge-soft-{{ $transaction_type_tones[$wt->transaction_type] ?? 'dark' }}">
                                        {{ $transaction_type_labels[$wt->transaction_type] ?? Str::headline((string) $wt->transaction_type) }}
                                    </span>
                                </td>
                                <td>
                                    @if($reference_route && $wt->reference && \Illuminate\Support\Facades\Route::has($reference_route[0]))
                                        <a class="text-title text-hover-primary" href="{{ route($reference_route[0], $wt->reference) }}">{{ $reference_route[1] }} #{{ $wt->reference }}</a>
                                    @elseif($reference_route && $wt->reference)
                                        <span class="text-title">{{ $reference_route[1] }} #{{ $wt->reference }}</span>
                                    @elseif($wt->transaction_type === 'point_to_wallet')
                                        <span class="d-block text-title">{{ translate('Wallet transfer') }}</span>
                                        @if($wt->reference)
                                            <span class="d-block fs-12 text-muted" title="{{ $wt->reference }}">#{{ Str::upper(Str::limit($wt->reference, 8, '')) }}</span>
                                        @endif
                                    @else
                                        <span class="text-muted">{{ $wt->reference ?: translate('messages.N/A') }}</span>
                                    @endif
                                </td>
                                <td class="col--numeric" data-order="{{ $points }}">
                                    <span class="font-semibold {{ $points >= 0 ? 'text-success' : 'text-danger' }}">{{ $points >= 0 ? '+' : '−' }}{{ number_format(abs($points), floor(abs($points)) == abs($points) ? 0 : 2) }}</span>
                                </td>
                                <td class="col--numeric" data-order="{{ $wt->balance }}">
                                    <span class="text-title">{{ number_format($wt->balance, floor($wt->balance) == $wt->balance ? 0 : 2) }}</span>
                                </td>
                                <td data-order="{{ $wt->created_at }}">
                                    <span class="table-when">
                                        <span class="table-when__day">{{ Helpers::date_format($wt->created_at) }}</span>
                                        <span class="table-when__ago">{{ Helpers::time_format($wt->created_at) }}</span>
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

            <form class="card-body sidebar-body sidebar-scrollbar" method="get" action="{{ route('admin.users.customer.loyalty-point.report') }}" id="loyalty_filter_form">
                <small class="text-cap mb-3">{{ translate('Transaction type') }}</small>
                <select name="transaction_type" class="form-control js-select2-custom">
                    <option value="all">{{ translate('All type') }}</option>
                    @foreach($transaction_type_labels as $value => $label)
                        <option value="{{ $value }}" {{ request('transaction_type') === $value ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>

                <hr class="my-4">

                <small class="text-cap mb-3">{{ translate('Customer') }}</small>
                <select name="customer_id" class="form-control js-loyalty-customer-select" data-placeholder="{{ translate('Select customer') }}">
                    <option value="">{{ translate('Select customer') }}</option>
                    @if($selected_customer)
                        <option value="{{ $selected_customer->id }}" selected>{{ $selected_customer->f_name . ' ' . $selected_customer->l_name }} ({{ $selected_customer->phone }})</option>
                    @endif
                </select>

                <hr class="my-4">

                <small class="text-cap mb-3">{{ translate('Duration') }}</small>
                <select name="filter" class="form-control js-select2-custom" id="loyalty_duration">
                    @foreach($duration_labels as $value => $label)
                        <option value="{{ $value }}" {{ $filter === $value ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>

                <div class="fd-daterange mt-3 {{ $filter === 'custom' ? '' : 'd-none' }}" id="loyalty_custom_range">
                    <div class="fd-daterange__field">
                        <label class="fd-sublabel" for="loyalty_from_date">{{ translate('From') }}</label>
                        <input type="date" name="from" class="form-control" id="loyalty_from_date" value="{{ request('from') }}" {{ $filter === 'custom' ? 'required' : 'disabled' }}>
                    </div>
                    <div class="fd-daterange__field">
                        <label class="fd-sublabel" for="loyalty_to_date">{{ translate('To') }}</label>
                        <input type="date" name="to" class="form-control" id="loyalty_to_date" value="{{ request('to') }}" {{ $filter === 'custom' ? 'required' : 'disabled' }}>
                    </div>
                </div>

                <div class="card-footer sidebar-footer">
                    <div class="row gx-2">
                        <div class="col">
                            <a class="btn btn-block btn-white" href="{{ route('admin.users.customer.loyalty-point.report') }}">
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
            $('.js-loyalty-customer-select').select2({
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

            $('#loyalty_duration').on('change', function () {
                var custom = $(this).val() === 'custom';
                $('#loyalty_custom_range').toggleClass('d-none', !custom).find('input').prop('disabled', !custom).prop('required', custom);
            });
        });
    </script>
@endpush
