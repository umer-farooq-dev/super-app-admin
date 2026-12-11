@extends('layouts.admin.app')

@section('title', translate('Trip report'))

@push('css_or_js')
@endpush

@section('content')
    @php
        $report_filters = array_filter(request()->only(['zone_id', 'provider_id', 'customer_id', 'driven_by', 'filter', 'from', 'to']), fn ($value) => !in_array($value, [null, '', 'all', 'all_time'], true));
        $report_filter_count = count(array_diff_key($report_filters, ['to' => true]));
        $trip_status_badges = [
            'pending' => ['label' => translate('Pending'), 'tone' => 'info'],
            'confirmed' => ['label' => translate('messages.confirmed'), 'tone' => 'info'],
            'accepted' => ['label' => translate('Accepted'), 'tone' => 'info'],
            'ongoing' => ['label' => translate('Ongoing'), 'tone' => 'warning'],
            'picked_up' => ['label' => translate('Out for delivery'), 'tone' => 'warning'],
            'handover' => ['label' => translate('messages.handover'), 'tone' => 'warning'],
            'completed' => ['label' => translate('messages.Completed'), 'tone' => 'success'],
            'failed' => ['label' => translate('Payment failed'), 'tone' => 'danger'],
            'canceled' => ['label' => translate('Canceled'), 'tone' => 'danger'],
            'refund_request_canceled' => ['label' => translate('Refund request canceled'), 'tone' => 'danger'],
        ];
    @endphp
    <div class="content container-fluid">
        <div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h1 class="page-header-title">
                    <span class="page-header-icon">
                        <img src="{{asset('/public/assets/admin/img/outline/report-search.svg')}}" alt="">
                    </span>
                    <span>{{ translate('Trip report') }}</span>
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
            'total' => ['label' => translate('Total trips'), 'value' => $trips->total()],
            'cards' => [
                ['label' => translate('messages.In progress trips'), 'hint' => translate('This count includes all the pending & confirmed trips'), 'icon' => 'tio-time', 'tone' => 'blue', 'value' => $total_progress_count],
                ['label' => translate('messages.Ongoing trips'), 'icon' => 'tio-car', 'tone' => 'amber', 'value' => $total_ongoing_count],
                ['label' => translate('messages.Completed trips'), 'icon' => 'tio-checkmark-circle-outlined', 'tone' => 'green', 'value' => $total_completed_count],
                ['label' => translate('messages.Canceled trips'), 'icon' => 'tio-clear-circle-outlined', 'tone' => 'red', 'value' => $total_canceled_count],
            ],
        ])

        <div class="card">
            <div class="card-header border-0 py-2">
                <div class="search--button-wrapper">
                    <h3 class="card-title">
                        {{ translate('Total trips') }} <span class="badge badge-soft-secondary" id="countItems">{{ $trips->total() }}</span>
                    </h3>
                    <form class="search-form">
                        @foreach($report_filters as $name => $value)
                            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                        @endforeach
                        <div class="input--group input-group input-group-merge input-group-flush">
                            <input name="search" type="search" class="form-control" value="{{request()->query('search')}}" placeholder="{{ translate('Search by trip ID') }}">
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
                                href="{{ route('admin.transactions.rental.report.trip-report-export', array_merge(request()->query(), ['type' => 'excel'])) }}">
                                <img class="avatar avatar-xss avatar-4by3 mr-2"
                                    src="{{ asset('public/assets/admin/svg/components/excel.svg') }}"
                                    alt="Image Description">
                                Excel
                            </a>
                            <a id="export-csv" class="dropdown-item"
                                href="{{ route('admin.transactions.rental.report.trip-report-export', array_merge(request()->query(), ['type' => 'csv'])) }}">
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
                                <th class="text-capitalize border-top border-bottom">{{ translate('messages.Trip ID') }}</th>
                                <th class="text-capitalize border-top border-bottom">{{ translate('Rent type') }}</th>
                                <th class="text-capitalize border-top border-bottom">{{ translate('Provider information') }}</th>
                                <th class="text-capitalize border-top border-bottom">{{ translate('Customer information') }}</th>
                                <th class="text-capitalize border-top border-bottom">{{ translate('Total fare of vehicle') }}</th>
                                <th class="text-capitalize border-top border-bottom">{{ translate('Discount on vehicle') }}</th>
                                <th class="text-capitalize border-top border-bottom">{{ translate('Coupon discount') }}</th>
                                <th class="text-capitalize border-top border-bottom">{{ translate('Referral discount') }}</th>
                                <th class="text-capitalize border-top border-bottom">{{ translate('messages.Pro discount') }}</th>
                                <th class="text-capitalize border-top border-bottom">{{ translate('messages.Total discounted amount') }}</th>
                                <th class="text-capitalize border-top border-bottom text-center">{{ translate('messages.tax') }}</th>
                                <th class="text-capitalize border-top border-bottom text-center">{{ \App\CentralLogics\Helpers::additional_charge_label() }}</th>
                                <th class="text-capitalize border-top border-bottom text-center">{{ translate('Extra time') }}</th>
                                <th class="text-capitalize border-top border-bottom text-center">{{ translate('Fuel & toll') }}</th>
                                <th class="text-capitalize border-top border-bottom">{{ translate('Total trip amount') }}</th>
                                <th class="text-capitalize border-top border-bottom">{{ translate('Total amount received by') }}</th>
                                <th class="text-capitalize border-top border-bottom">{{ translate('messages.Payment method') }}</th>
                                <th class="text-capitalize border-top border-bottom">{{ translate('Trip status') }}</th>
                                <th class="text-capitalize border-top border-bottom text-center">{{ translate('messages.Action') }}
                                </th>
                            </tr>
                        </thead>
                        <tbody id="set-rows">
                            @foreach ($trips as $trip)
                                <tr class="status-{{ $trip['trip_status'] }} class-all">
                                    <td class="table-column-pl-0">
                                        <a
                                            href="{{ route('admin.rental.trip.details', $trip->id) }}">{{ $trip['id'] }}</a>
                                    </td>
                                    <td class="text-capitalize">{{ \Modules\Rental\Support\RentalTripPresenter::rentType($trip) }}</td>
                                    <td  class="text-capitalize">
                                        @if($trip->provider)
                                            {{Str::limit($trip->provider->name,25,'...')}}
                                        @else
                                            <label class="badge badge-danger">{{ translate('messages.invalid') }}</label>
                                        @endif
                                    </td>
                                    <td>
                                        @if($trip->is_guest)
                                        @php($customer_details = $trip['user_info'])
                                        <strong>{{$customer_details['contact_person_name']}}</strong>
                                        <div>{{$customer_details['contact_person_number']}}</div>

                                        @elseif ($trip->customer)
                                        <a class="text-body text-capitalize"
                                            href="{{ route('admin.users.customer.view', [$trip['user_id']]) }}">
                                            <strong>{{ $trip->customer['f_name'] . ' ' . $trip->customer['l_name'] }}</strong>
                                        </a>
                                        @else
                                            <label class="badge badge-danger">{{ translate('messages.Invalid customer data') }}</label>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="text-right mw--85px">
                                            <div>
                                                {{ \App\CentralLogics\Helpers::number_format_short(\Modules\Rental\Support\RentalTripPresenter::vehicleFare($trip)) }}
                                            </div>
                                            @if ($trip->payment_status == 'paid')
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
                                        {{ \App\CentralLogics\Helpers::number_format_short( $trip['discount_on_trip'] ) }}
                                    </td>
                                    <td class="text-center mw--85px">
                                        {{ \App\CentralLogics\Helpers::number_format_short($trip['coupon_discount_amount']) }}
                                    </td>
                                    <td class="text-center mw--85px">
                                        {{ \App\CentralLogics\Helpers::number_format_short($trip['ref_bonus_amount']) }}
                                    </td>
                                    <td class="text-center mw--85px">
                                        {{ \App\CentralLogics\Helpers::number_format_short($trip->proDiscount?->amount_saved ?? 0) }}
                                    </td>
                                    <td class="text-center mw--85px">
                                        {{ \App\CentralLogics\Helpers::number_format_short($trip['coupon_discount_amount'] + $trip['discount_on_trip'] + $trip['ref_bonus_amount'] + ($trip->proDiscount?->amount_saved ?? 0))  }}
                                    </td>
                                    <td class="text-center mw--85px white-space-nowrap">
                                        {{ \App\CentralLogics\Helpers::number_format_short($trip['tax_amount']) }}
                                    </td>
                                    <td class="text-center mw--85px">
                                        {{ \App\CentralLogics\Helpers::number_format_short($trip['additional_charge']) }}
                                    </td>
                                    <td class="text-center mw--85px">
                                        {{ \App\CentralLogics\Helpers::number_format_short($trip['extra_time_charge']) }}
                                    </td>
                                    <td class="text-center mw--85px">
                                        {{ \App\CentralLogics\Helpers::number_format_short($trip['pass_through_amount']) }}
                                    </td>
                                    <td>
                                        <div class="text-right mw--85px">
                                            <div>
                                                {{ \App\CentralLogics\Helpers::number_format_short($trip['trip_amount']) }}
                                            </div>
                                            @if ($trip->payment_status == 'paid')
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
                                        {{isset($trip->trip_transaction) ? $trip->trip_transaction->received_by : translate('messages.Not received yet')}}
                                    </td>
                                    <td class="text-center mw--85px text-capitalize">
                                            {{ payment_method_label($trip['payment_method']) }}
                                    </td>
                                    <td class="text-center mw--85px text-capitalize">
                                        @php($badge = $trip_status_badges[$trip['trip_status']] ?? ['label' => ucfirst(str_replace('_', ' ', $trip['trip_status'])), 'tone' => 'secondary'])
                                        <span class="badge badge-soft-{{ $badge['tone'] }}">{{ $badge['label'] }}</span>

                                    </td>


                                    <td>
                                        <div class="btn--container justify-content-center">
                                            <a class="ml-2 btn btn-sm action-btn action-btn--view"
                                                href="{{ route('admin.rental.trip.details', $trip->id) }}">
                                                <i class="tio-visible-outlined"></i>
                                            </a>
                                            <a class="ml-2 btn btn-sm btn--primary btn-outline-primary action-btn"
                                                href="{{ route('admin.transactions.rental.trip.generate-invoice', ['id' => $trip['id']]) }}">
                                                <i class="tio-print"></i>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    @if (count($trips) !== 0)
                        <hr>
                    @endif
                    @if (count($trips) === 0)
                        <div class="empty--data">
                            <img src="{{ asset('/public/assets/admin/svg/illustrations/sorry.svg') }}" alt="public">
                            <h5>
                                {{ translate('No data found') }}
                            </h5>
                        </div>
                    @endif
                </div>
                <div class="page-area">
                    {!! $trips->links() !!}
                </div>


            </div>
        </div>
    </div>

    <div id="datatableFilterSidebar" class="filter-drawer sidebar sidebar-bordered sidebar-box-shadow">
        <div class="card card-lg sidebar-card sidebar-footer-fixed">
            @include('partials._filter-drawer-head', [
                'fd_title' => translate('Trip filter'),
            ])

            <form class="card-body sidebar-body sidebar-scrollbar" method="get" id="report_filter_form">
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
                <select name="provider_id" id="report_store" data-get-url="{{ route('admin.store.get-providers') }}" data-placeholder="{{ translate('Select provider') }}" class="form-control">
                    @if (isset($provider))
                        <option value="{{ $provider->id }}" selected>{{ $provider->name }}</option>
                    @else
                        <option value="all" selected>{{ translate('All providers') }}</option>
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

                @include('rental::shared._report-rent-type-filter')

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
                            <a class="btn btn-block btn-white" href="{{ request()->fullUrlWithoutQuery(['zone_id', 'provider_id', 'customer_id', 'driven_by', 'filter', 'from', 'to', 'page']) }}">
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

