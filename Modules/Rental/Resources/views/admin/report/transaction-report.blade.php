@extends('layouts.admin.app')

@section('title', translate('Transaction report'))

@push('css_or_js')
@endpush

@section('content')
    @php($rental_txn_filters = array_filter(request()->only(['zone_id', 'provider_id', 'driven_by', 'filter', 'from', 'to']), fn ($value) => !in_array($value, [null, '', 'all', 'all_time'], true)))
    @php($rental_txn_filter_count = count(array_diff_key($rental_txn_filters, ['to' => true])))
    <div class="content container-fluid">
        <div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h1 class="page-header-title">
                    <span class="page-header-icon">
                        <img src="{{ asset('public/assets/admin/img/outline/report.svg') }}" alt="">
                    </span>
                    <span>
                        {{ translate('Transaction report') }}
                        @if (isset($filter) && $filter != 'all_time')
                            <span class="mb-0 h6 badge badge-soft-success ml-2" id="itemCount">( {{ request('from') ?: session('from_date') }} -
                                {{ request('to') ?: session('to_date') }} )</span>
                        @endif
                    </span>
                </h1>
            </div>
            <a class="btn btn-sm btn-white min-height-40 filter-button-show" href="javascript:;"
               role="button" aria-expanded="false" aria-controls="datatableFilterSidebar">
                <i class="tio-filter-list mr-1"></i> {{ translate('messages.Filter') }}
                @if($rental_txn_filter_count)
                    <span class="badge badge-success badge-pill ml-1">{{ $rental_txn_filter_count }}</span>
                @endif
            </a>
        </div>
        @php($rental_txn_cards = [
            ['label' => translate('Completed transaction'), 'hint' => translate('After a successful trip completion, the full trip amount goes to this section.'), 'icon' => 'tio-checkmark-circle-outlined', 'tone' => 'teal', 'value' => $totalAmount],
            ['label' => translate('Admin earning'), 'hint' => translate('After a successful trip completion, the admin commission and service fee will be added to the admin\'s earnings.'), 'icon' => 'tio-money-vs', 'tone' => 'blue', 'value' => $adminEarned],
            ['label' => translate('Provider earnings'), 'hint' => translate('After a successful trip completion, the trip amount without discount will be added to the provider\'s earnings'), 'icon' => 'tio-car', 'tone' => 'green', 'value' => $providerEarned, 'note' => $providerTaxNote],
        ])
        <div class="mdb-kpis mdb-kpis--fluid mb-20">
            @foreach ($rental_txn_cards as $card)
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
                    <h3 class="card-title">{{ translate('messages.Trip transactions') }}
                        @if ($tripTransactions->total() > 0)
                            <span class="badge badge-soft-secondary ml-2 rounded-circle" id="countItems">{{ $tripTransactions->total() }}</span>
                        @endif
                    </h3>
                    <form class="search-form">
                        @foreach($rental_txn_filters as $name => $value)
                            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                        @endforeach
                        <div class="input--group input-group">
                            <input class="form-control" placeholder="{{ translate('Search by trip ID') }}"
                                value="{{ request()?->search ?? null }}" type="search" name="search">
                            <button type="submit" class="btn btn--secondary"><i class="tio-search"></i></button>
                        </div>
                    </form>
                    @if(request()->input('search'))
                        <a class="btn btn--primary ml-2" href="{{ request()->fullUrlWithoutQuery(['search', 'page']) }}"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</a>
                    @endif
                    <div class="hs-unfold ml-3 flex-grow-0">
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
                                href="{{ route('admin.transactions.rental.report.transaction-report-export', array_merge(request()->query(), ['type' => 'excel'])) }}">
                                <img class="avatar avatar-xss avatar-4by3 mr-2"
                                    src="{{ asset('public/assets/admin/svg/components/excel.svg') }}"
                                    alt="Image Description">
                                Excel
                            </a>
                            <a id="export-csv" class="dropdown-item"
                                href="{{ route('admin.transactions.rental.report.transaction-report-export', array_merge(request()->query(), ['type' => 'csv'])) }}">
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
                        <thead class="thead-light">
                            <tr>
                                <th class="border-0">{{ translate('SL') }}</th>
                                <th class="border-0">{{ translate('messages.Trip ID') }}</th>
                                <th class="border-0">{{ translate('Rent type') }}</th>
                                <th class="border-0">{{ translate('messages.Provider') }}</th>
                                <th class="border-0">{{ translate('messages.Customer') }}</th>
                                <th class="border-0 min-w-120">{{ translate('Total trip amount') }}</th>
                                <th class="border-0">{{ translate('Discount on vehicle') }}</th>
                                <th class="border-0">{{ translate('Coupon discount') }}</th>
                                <th class="border-0">{{ translate('Referral discount') }}</th>
                                <th class="border-0">{{ translate('messages.Pro discount') }}</th>
                                <th class="border-0">{{ translate('messages.Total discounted amount') }}</th>
                                <th class="border-0">{{ translate('VAT/tax') }}</th>
                                <th class="border-0">{{ translate('Extra time') }}</th>
                                <th class="border-0">{{ translate('Fuel & toll') }}</th>
                                <th class="border-0">{{ translate('Admin commission') }}</th>
                                <th class="border-0">
                                    {{ \App\CentralLogics\Helpers::additional_charge_label() }}
                                </th>
                                <th class="border-0">{{ translate('Admin discount') }}</th>
                                <th class="min-w-140 text-capitalize">{{ translate('Admin net income') }}</th>
                                <th class="border-0 text-capitalize">{{ translate('messages.Provider discount') }}</th>
                                <th class="min-w-140 text-capitalize">{{ translate('Provider net income') }}</th>
                                <th class="border-0 min-w-120 text-capitalize">{{ translate('Total amount received by') }}</th>
                                <th class="border-top border-bottom text-capitalize">
                                    {{ translate('messages.Payment method') }}</th>
                                <th class="border-0 text-capitalize">{{ translate('Payment status') }}</th>
                                <th class="border-0 text-center">{{ translate('messages.Action') }}</th>
                            </tr>
                        </thead>
                        <tbody id="set-rows">
                            @foreach ($tripTransactions as $k => $ot)
                                <tr scope="row">
                                    <td>{{ $k + $tripTransactions->firstItem() }}</td>
                                    <td><a
                                            href="{{ route('admin.transactions.rental.trip.details', $ot->trip_id) }}">{{ $ot->trip_id }}</a>
                                    </td>
                                    <td class="text-capitalize">{{ \Modules\Rental\Support\RentalTripTypes::flowLabel($ot->driven_by) }}</td>
                                    <td class="text-capitalize">
                                        {{ Str::limit($ot?->trip?->provider?->name ?? translate('No data found'), 25, '...') }}
                                    </td>
                                    <td class="white-space-nowrap">
                                        @if ($ot->trip?->customer)
                                            <a class="text-body text-capitalize"
                                                href="{{ route('admin.users.customer.view', [$ot->trip['user_id']]) }}">
                                                <strong>{{ $ot->trip?->customer?->f_name . ' ' . $ot->trip?->customer?->l_name }}</strong>
                                            </a>
                                        @elseif($ot->trip?->user_info['contact_person_name'])
                                            <a class="text-body text-capitalize" href="#">
                                                <strong>{{ $ot->trip?->user_info['contact_person_name'] }}</strong>
                                            </a>
                                        @else
                                            {{ translate('messages.Guest user') }}
                                        @endif

                                    </td>
                                    <td class="white-space-nowrap">
                                        {{ \App\CentralLogics\Helpers::format_currency($ot->trip_amount) }}</td>

                                    <td class="white-space-nowrap">
                                        {{ \App\CentralLogics\Helpers::format_currency($ot->trip?->discount_on_trip) }}</td>

                                    <td class="white-space-nowrap">
                                        {{ \App\CentralLogics\Helpers::format_currency($ot->trip['coupon_discount_amount']) }}
                                    </td>
                                    <td class="white-space-nowrap">
                                        {{ \App\CentralLogics\Helpers::format_currency($ot->trip['ref_bonus_amount']) }}
                                    </td>
                                    <td class="white-space-nowrap">
                                        {{ \App\CentralLogics\Helpers::format_currency($ot->trip?->proDiscount?->amount_saved ?? 0) }}
                                    </td>
                                    <td class="white-space-nowrap">
                                        {{ \App\CentralLogics\Helpers::format_currency($ot->trip['coupon_discount_amount'] + $ot->trip['ref_bonus_amount'] + $ot->trip?->discount_on_trip + ($ot->trip?->proDiscount?->amount_saved ?? 0)) }}
                                    </td>

                                    <td class="white-space-nowrap">
                                        {{ \App\CentralLogics\Helpers::format_currency($ot->tax) }}</td>
                                    <td class="white-space-nowrap">
                                        {{ \App\CentralLogics\Helpers::format_currency($ot->extra_time_amount) }}</td>
                                    <td class="white-space-nowrap">
                                        {{ \App\CentralLogics\Helpers::format_currency($ot->pass_through_amount) }}</td>

                                    <td class="white-space-nowrap">
                                        {{ \App\CentralLogics\Helpers::format_currency($ot->admin_commission) }}</td>


                                    <td class="white-space-nowrap">
                                        {{ \App\CentralLogics\Helpers::format_currency($ot->additional_charge) }}</td>
                                    <td class="white-space-nowrap">
                                        {{ \App\CentralLogics\Helpers::format_currency($ot->admin_expense) }}</td>


                                    <td class="white-space-nowrap">
                                        {{ \App\CentralLogics\Helpers::format_currency($ot->admin_net_income) }}</td>
                                    <td class="white-space-nowrap">
                                        {{ \App\CentralLogics\Helpers::format_currency($ot->store_expense) }}</td>
                                    <td class="white-space-nowrap">
                                        {{ \App\CentralLogics\Helpers::format_currency($ot->store_amount - $ot->tax) }}
                                    </td>
                                    @if ($ot->received_by == 'admin')
                                        <td class="text-capitalize white-space-nowrap">{{ translate('messages.admin') }}
                                        </td>
                                    @elseif ($ot->received_by == 'vendor')
                                        <td class="text-capitalize white-space-nowrap">
                                            {{ translate('messages.Provider') }}</td>
                                    @endif
                                    <td class="mw--85px text-capitalize min-w-120 ">
                                        {{ payment_method_label($ot->trip['payment_method']) }}
                                    </td>
                                    <td class="text-capitalize white-space-nowrap">
                                        <span class="badge badge-soft-success">
                                            {{ translate('messages.Completed') }}
                                        </span>
                                    </td>

                                    <td>
                                        <div class="btn--container justify-content-center">
                                            <a class="btn btn-outline-success square-btn btn-sm mr-1 action-btn"
                                                href="{{ route('admin.transactions.rental.report.generate-statement', [$ot['id']]) }}">
                                                <i class="tio-download-to"></i>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if (count($tripTransactions) !== 0)
                    <hr>
                @endif
                <div class="page-area px-3">
                    {!! $tripTransactions->links() !!}
                </div>
                @if (count($tripTransactions) === 0)
                    <div class="empty--data">
                        <img src="{{ asset('/public/assets/admin/svg/illustrations/sorry.svg') }}" alt="public">
                        <h5>
                            {{ translate('No data found') }}
                        </h5>
                    </div>
                @endif
            </div>
        </div>
    </div>

    <div id="datatableFilterSidebar" class="filter-drawer sidebar sidebar-bordered sidebar-box-shadow">
        <div class="card card-lg sidebar-card sidebar-footer-fixed">
            @include('partials._filter-drawer-head', [
                'fd_title' => translate('Transaction filter'),
            ])

            <form class="card-body sidebar-body sidebar-scrollbar" method="get" id="rental_txn_filter_form">
                @if(request('search'))
                    <input type="hidden" name="search" value="{{ request('search') }}">
                @endif

                <small class="text-cap mb-3">{{ translate('Zone') }}</small>
                <select name="zone_id" id="zone" class="form-control js-select2-custom">
                    <option value="all">{{ translate('All zones') }}</option>
                    @foreach (\App\CentralLogics\Helpers::zones_dropdown() as $z)
                        <option value="{{ $z['id'] }}" {{ isset($zone) && $zone->id == $z['id'] ? 'selected' : '' }}>{{ $z['name'] }}</option>
                    @endforeach
                </select>

                <hr class="my-4">

                <small class="text-cap mb-3">{{ translate('Provider') }}</small>
                <select name="provider_id" id="rental_txn_provider"
                        data-get-provider-url="{{ route('admin.store.get-providers') }}"
                        data-zone-id="{{ isset($zone) ? $zone->id : '' }}"
                        data-module-id="{{ request('module_id') ?? '' }}"
                        data-placeholder="{{ translate('Select provider') }}"
                        class="js-data-example-ajax form-control">
                    @if (isset($provider))
                        <option value="{{ $provider->id }}" selected>{{ $provider->name }}</option>
                    @else
                        <option value="all" selected>{{ translate('All providers') }}</option>
                    @endif
                </select>

                <hr class="my-4">

                @include('rental::shared._report-rent-type-filter')

                <small class="text-cap mb-3">{{ translate('Duration') }}</small>
                <select name="filter" id="rental_txn_duration" class="form-control js-select2-custom">
                    <option value="all_time" {{ $filter == 'all_time' ? 'selected' : '' }}>{{ translate('All time') }}</option>
                    <option value="this_year" {{ $filter == 'this_year' ? 'selected' : '' }}>{{ translate('This year') }}</option>
                    <option value="previous_year" {{ $filter == 'previous_year' ? 'selected' : '' }}>{{ translate('Previous year') }}</option>
                    <option value="this_month" {{ $filter == 'this_month' ? 'selected' : '' }}>{{ translate('This month') }}</option>
                    <option value="this_week" {{ $filter == 'this_week' ? 'selected' : '' }}>{{ translate('This week') }}</option>
                    <option value="custom" {{ $filter == 'custom' ? 'selected' : '' }}>{{ translate('Custom') }}</option>
                </select>

                <div class="fd-daterange mt-3 {{ $filter == 'custom' ? '' : 'd-none' }}" id="rental_txn_custom_range">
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
                            <a class="btn btn-block btn-white" href="{{ request()->fullUrlWithoutQuery(['zone_id', 'provider_id', 'driven_by', 'filter', 'from', 'to', 'page']) }}">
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
    <script src="{{asset('Modules/Rental/public/assets/js/admin/view-pages/transaction-report.js')}}"></script>


@endpush
