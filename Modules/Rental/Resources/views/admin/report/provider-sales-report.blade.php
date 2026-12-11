@extends('layouts.admin.app')

@section('title', translate('Provider sales report'))

@push('css_or_js')
    <meta name="csrf-token" content="{{ csrf_token() }}">
@endpush

@section('content')
    @php
        $report_filters = array_filter(request()->only(['zone_id', 'provider_id', 'filter', 'from', 'to']), fn ($value) => !in_array($value, [null, '', 'all', 'all_time'], true));
        $report_filter_count = count(array_diff_key($report_filters, ['to' => true]));
    @endphp

    <div class="content container-fluid">
        @php
            $from = (request('from') ?: session('from_date'));
            $to = (request('to') ?: session('to_date'));
        @endphp

        <div class="page-header report-page-header">
            <div class="d-flex">
                <img src="{{ asset('public/assets/admin/img/outline/report-search.svg') }}" class="page-header-icon" alt="">
                <div class="w-0 flex-grow-1 pl-3">
                    <h1 class="page-header-title">
                        {{ translate('Provider report') }}
                    </h1>
                    <span>
                        {{ translate('Monitor provider\'s business analytics & reports') }}
                    </span>
                </div>
            </div>
        </div>

        <ul class="nav nav-tabs page-header-tabs mb-2">
            <li class="nav-item">
                <a href="{{route('admin.transactions.rental.report.provider-summary-report')}}" class="nav-link">{{translate('Summary report')}}</a>
            </li>
            <li class="nav-item">
                <a href="{{route('admin.transactions.rental.report.provider-sales-report')}}" class="nav-link active">{{translate('Vehicle report')}}</a>
            </li>
            <li class="nav-item">
                <a href="{{ route('admin.transactions.rental.report.provider-trip-report') }}" class="nav-link">{{translate('Trip report')}}</a>
            </li>
        </ul>



        <div class="store-report-content store-report-content--chart-row mt-11px">
            <div class="left-content">
                <div class="left-content-card">
                    <img src="{{ asset('/public/assets/admin/img/report/gross.svg') }}" alt="">
                    <div class="info">
                        <h4 class="subtitle">
                            {{ \App\CentralLogics\Helpers::number_format_short($trip_totals->trip_amount) }}</h4>
                        <h6 class="subtext">{{ translate('Total trip amount') }}</h6>
                    </div>
                </div>
                <div class="left-content-card">
                    <img src="{{ asset('/public/assets/admin/img/report/tax.svg') }}" alt="">
                    <div class="info">
                        <h4 class="subtitle">
                            {{ \App\CentralLogics\Helpers::number_format_short($trip_totals->tax_amount) }}</h4>
                        <h6 class="subtext">{{ translate('Total tax') }}</h6>
                    </div>
                </div>
                <div class="left-content-card">
                    <img src="{{ asset('/public/assets/admin/img/report/commission.svg') }}" alt="">
                    <div class="info">
                        <h4 class="subtitle">
                            {{ \App\CentralLogics\Helpers::number_format_short($trip_totals->admin_commission - $trip_totals->admin_expense) }}
                        </h4>
                        <h6 class="subtext">{{ translate('Total commission') }}</h6>
                    </div>
                </div>
            </div>
            <div class="center-chart-area">
                <div class="center-chart-header">
                    <h4 class="title">{{ translate('Total trip') }}</h4>
                    <h5 class="subtitle">{{ translate('Average trip value') }}:
                        {{ $trip_totals->trips_count > 0 ? \App\CentralLogics\Helpers::number_format_short($trip_totals->trip_amount / $trip_totals->trips_count) : 0 }}
                        <span class="input-label-secondary text--title" data-toggle="tooltip"
                    data-placement="right"
                    data-original-title="{{ translate('This average trip value is calculated from all completed trips.') }}">
                    <i class="tio-info-outined"></i>
                </span>
                    </h5>
                </div>


                <canvas id="updatingData" class="store-center-chart"
                    data-chart-labels='[{{ implode(",",$label) }}]'
                    data-chart-data='[{{ implode(",",$data) }}]'
                    data-chart-currency-symbol="{{ \App\CentralLogics\Helpers::currency_symbol() }}">
                </canvas>

            </div>
            <div class="right-content">
                <div class="card h-100 bg-white payment-statistics-shadow">
                    <div class="card-body d-flex flex-column justify-content-center">
                        <div class="earning-statistics-content">
                            <h6 class="subtitle">{{ translate('Total provider earnings') }}</h6>
                            <h3 class="title">
                                {{ \App\CentralLogics\Helpers::number_format_short($trip_totals->store_amount) }}
                            </h3>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="mt-11px card">
            <div class="card-header border-0 py-2">
                <div class="search--button-wrapper">
                    <h5 class="card-title">{{ translate('Total trips') }}</h5>
                    <form class="search-form">
                        @foreach($report_filters as $name => $value)
                            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                        @endforeach
                        <div class="input-group input--group">
                            <input id="datatableSearch_" type="search" name="search" class="form-control"
                                placeholder="{{ translate('Search by vehicle') }}"
                                aria-label="{{ translate('messages.Search') }}" value="{{ request()?->search ?? null}}" required>
                            <button type="button" class="btn btn--secondary"><i class="tio-search"></i></button>

                        </div>
                    </form>
                    @if(request()->input('search'))
                        <a class="btn btn--primary ml-2" href="{{ request()->fullUrlWithoutQuery(['search', 'page']) }}"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</a>
                    @endif
                    <div class="hs-unfold ml-3 flex-grow-0">
                        <a class="btn btn-sm btn-white min-height-40 filter-button-show" href="javascript:;"
                           role="button" aria-expanded="false" aria-controls="datatableFilterSidebar">
                            <i class="tio-filter-list mr-1"></i> {{ translate('messages.Filter') }}
                            @if($report_filter_count)
                                <span class="badge badge-success badge-pill ml-1">{{ $report_filter_count }}</span>
                            @endif
                        </a>
                    </div>
                    <div class="hs-unfold mr-2 flex-grow-0">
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
                                href="{{ route('admin.transactions.rental.report.provider-sales-report-export', array_merge(request()->query(), ['type' => 'excel'])) }}">
                                <img class="avatar avatar-xss avatar-4by3 mr-2"
                                    src="{{ asset('public/assets/admin') }}/svg/components/excel.svg"
                                    alt="Image Description">
                                Excel
                            </a>
                            <a id="export-csv" class="dropdown-item"
                                href="{{ route('admin.transactions.rental.report.provider-sales-report-export', array_merge(request()->query(), ['type' => 'csv'])) }}">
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
                <div class="table-responsive">
                    <table class="table table-borderless">
                        <thead class="thead-light white--space-false">
                            <tr>
                                <th class="border-top border-bottom text-capitalize">{{ translate('SL') }}</th>
                                <th class="border-top border-bottom text-capitalize">{{ translate('Vehicle information') }}</th>
                                <th class="border-top border-bottom text-capitalize text-center">{{ translate('Total trip') }}</th>
                                <th class="border-top border-bottom text-capitalize text-center">
                                    {{ translate('Total trip amount') }}</th>
                                <th class="border-top border-bottom text-capitalize text-center">
                                    {{ translate('Discount given') }}</th>
                                <th class="border-top border-bottom text-capitalize text-center">{{ translate('Action') }}
                                </th>
                            </tr>
                        </thead>
                        <tbody id="set-rows">

                            @foreach ($vehicles as $key => $vehicle)
                                <tr>
                                    <td>{{ $key + $vehicles->firstItem() }}</td>
                                    <td>
                                        <a class="media align-vehicle-center"
                                            href="{{ route('admin.rental.provider.vehicle.details', $vehicle->id)}}">
                                            <div class="media-body">
                                                <h5 class="text-hover-primary mb-0">{{ $vehicle['name'] }}</h5>
                                            </div>
                                        </a>
                                    </td>
                                    <td class="text-center">
                                        {{ $vehicle->trips_count ?? 0 }}
                                    </td>
                                    <td class="text-center">
                                        {{ \App\CentralLogics\Helpers::format_currency($vehicle->trips_sum_price) }}
                                    </td>
                                    <td class="text-center">
                                        {{ \App\CentralLogics\Helpers::format_currency($vehicle->total_discount) }}
                                    </td>
                                    <td>
                                        <div class="btn--container justify-content-center">
                                            <a href="{{ route('admin.rental.provider.vehicle.details', $vehicle->id)}}"
                                                class="btn action-btn action-btn--view">
                                                <i class="tio-visible-outlined"></i>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    @if (count($vehicles) === 0)
                        <div class="empty--data">
                            <img src="{{ asset('/public/assets/admin/svg/illustrations/sorry.svg') }}" alt="public">
                            <h5>
                                {{ translate('No data found') }}
                            </h5>
                        </div>
                    @endif
                </div>
                @if (count($vehicles) !== 0)
                    <hr>
                    <div class="page-area">
                        {!! $vehicles->withQueryString()->links() !!}
                    </div>
                @endif
            </div>


        </div>

        </div>

    <div id="datatableFilterSidebar" class="filter-drawer sidebar sidebar-bordered sidebar-box-shadow">
        <div class="card card-lg sidebar-card sidebar-footer-fixed">
            @include('partials._filter-drawer-head', [
                'fd_title' => translate('Provider filter'),
            ])

            <form class="card-body sidebar-body sidebar-scrollbar" method="get" id="report_filter_form">
                @if(request('search'))
                    <input type="hidden" name="search" value="{{ request('search') }}">
                @endif

                <small class="text-cap mb-3">{{ translate('Zone') }}</small>
                <select name="zone_id" class="form-control js-select2-custom" id="zone">
                    <option value="all">{{ translate('All zones') }}</option>
                    @foreach (\App\CentralLogics\Helpers::zones_dropdown() as $z)
                        <option value="{{ $z['id'] }}"
                        {{ isset($zone) && $zone->id == $z['id'] ? 'selected' : '' }}>
                        {{ $z['name'] }}
                        </option>
                    @endforeach
                </select>

                <hr class="my-4">

                <small class="text-cap mb-3">{{ translate('Provider') }}</small>
                <select name="provider_id" data-get-provider-url="{{route('admin.store.get-providers')}}" data-zone-id="{{ isset($zone) ? $zone->id : '' }}"
                    data-placeholder="{{ translate('Select provider') }}"
                    class="js-data-example-ajax form-control">
                    @if (isset($provider))
                        <option value="{{ $provider->id }}" selected>{{ $provider->name }}</option>
                    @else
                        <option value="all" selected>{{ translate('All providers') }}</option>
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
                        <input type="date" name="from" id="from_date" class="form-control" value="{{ (request('from') ?: session('from_date')) }}" {{ $filter == 'custom' ? 'required' : 'disabled' }}>
                    </div>
                    <div class="fd-daterange__field">
                        <label class="fd-sublabel" for="to_date">{{ translate('To') }}</label>
                        <input type="date" name="to" id="to_date" class="form-control" value="{{ (request('to') ?: session('to_date')) }}" {{ $filter == 'custom' ? 'required' : 'disabled' }}>
                    </div>
                </div>

                <div class="card-footer sidebar-footer">
                    <div class="row gx-2">
                        <div class="col">
                            <a class="btn btn-block btn-white" href="{{ request()->fullUrlWithoutQuery(['zone_id', 'provider_id', 'filter', 'from', 'to', 'page']) }}">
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
        <script src="{{ asset('public/assets/admin') }}/vendor/chart.js.extensions/chartjs-extensions.js"></script>
        <script src="{{ asset('public/assets/admin') }}/vendor/chartjs-plugin-datalabels/dist/chartjs-plugin-datalabels.min.js"> </script>
        @include('admin-views.report.partials._report-bar-chart')
        <script src="{{asset('Modules/Rental/public/assets/js/admin/view-pages/provider-sales-report.js')}}"></script>

        <script>
        "use strict";
        $(function () {
            $('#zone').on('change', function () {
                $('#datatableFilterSidebar select.js-data-example-ajax').each(function () {
                    $(this).val($(this).find('option[value="all"]').length ? 'all' : null).trigger('change');
                });
            });

            $('#report_duration').on('change', function () {
                const custom = $(this).val() === 'custom';
                $('#report_custom_range').toggleClass('d-none', !custom).find('input').prop('disabled', !custom).prop('required', custom);
            });
        });
    </script>
@endpush
