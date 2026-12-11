@extends('layouts.admin.app')

@section('title',translate('Vehicle report'))

@push('css_or_js')

@endpush

@section('content')
    @php
        $report_filters = array_filter(request()->only(['zone_id', 'provider_id', 'category_id', 'filter', 'from', 'to']), fn ($value) => !in_array($value, [null, '', 'all', 'all_time'], true));
        $report_filter_count = count(array_diff_key($report_filters, ['to' => true]));
    @endphp

    @php
        $from = (request('from') ?: session('from_date'));
        $to = (request('to') ?: session('to_date'));
    @endphp
    <div class="content container-fluid">
        <div class="page-header">
            <h1 class="page-header-title">
                <span class="page-header-icon">
                    <img src="{{asset('public/assets/admin/img/outline/report.svg')}}" alt="">
                </span>
                <span>
                    {{translate('Vehicle report')}}
                    @if (isset($filter) && $filter != 'all_time')
                    <span class="mb-0 h6 badge badge-soft-success ml-2"
                        id="itemCount">( {{ (request('from') ?: session('from_date')) }} - {{ (request('to') ?: session('to_date')) }} )</span>
                        @endif
                </span>
            </h1>
        </div>

        <div class="row card">
            <div class="card-header border-0 py-2">
                <div class="search--button-wrapper">
                    <h3 class="card-title">{{translate('Vehicle report table')}}
                        @if ($vehicles->total() > 0)
                            <span class="badge badge-soft-secondary ml-2 rounded-circle" id="countItems">{{ $vehicles->total() }}</span>
                        @endif
                    </h3>
                    <form class="search-form">
                        @foreach($report_filters as $name => $value)
                            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                        @endforeach
                    <div class="input--group input-group">
                        <input id="datatableSearch" name="search" type="search" class="form-control" placeholder="{{translate('Ex') . ' : ' . translate('Search by vehicle name')}}" value="{{ request()?->search ?? null}}" aria-label="{{translate('Search')}}">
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
                        <a class="js-hs-unfold-invoker btn btn-sm btn-white dropdown-toggle min-height-40" href="javascript:;"
                            data-hs-unfold-options='{
                                    "target": "#usersExportDropdown",
                                    "type": "css-animation"
                                }'>
                            <i class="tio-download-to mr-1"></i> {{ translate('messages.Export') }}
                        </a>

                        <div id="usersExportDropdown"
                            class="hs-unfold-content dropdown-unfold dropdown-menu dropdown-menu-sm-right">
                            <span class="dropdown-header">{{ translate('messages.Download options') }}</span>
                            <a id="export-excel" class="dropdown-item" href="{{route('admin.transactions.rental.report.vehicle-wise-export', array_merge(request()->query(), ['type' => 'excel']))}}">
                                <img class="avatar avatar-xss avatar-4by3 mr-2"
                                    src="{{ asset('public/assets/admin') }}/svg/components/excel.svg"
                                    alt="Image Description">
                                Excel
                            </a>
                            <a id="export-csv" class="dropdown-item" href="{{route('admin.transactions.rental.report.vehicle-wise-export', array_merge(request()->query(), ['type' => 'csv']))}}">
                                <img class="avatar avatar-xss avatar-4by3 mr-2"
                                    src="{{ asset('public/assets/admin') }}/svg/components/placeholder-csv-format.svg"
                                    alt="Image Description">
                                CSV
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <div class="table-responsive datatable-custom" id="table-div">
                <table id="datatable" class="table table-borderless table-thead-bordered table-nowrap card-table">
                    <thead class="thead-light">
                    <tr>
                        <th>{{translate('SL')}}</th>
                        <th class="w--2">{{translate('Vehicle information')}}</th>
                        <th>{{translate('Number of vehicles')}}</th>
                        <th class="w--2">{{translate('messages.Provider')}}</th>
                        <th>{{translate('messages.Hourly rate')}}</th>
                        <th>{{translate('messages.One way rate')}}</th>
                        <th>{{translate('messages.Day wise rate')}}</th>
                        <th>{{translate('messages.Total trip count')}}</th>
                        <th>{{translate('messages.Total trip vehicles')}}</th>
                        <th>{{translate('Total trip amount')}}</th>
                        <th>{{translate('Total discount given')}}</th>
                        <th>{{translate('Average trip value')}}</th>
                        <th>{{translate('messages.Average ratings')}}</th>
                    </tr>
                    </thead>

                    <tbody id="set-rows">

                    @foreach($vehicles as $key=>$vehicle)
                        <tr>
                            <td>{{$key+$vehicles->firstItem()}}</td>
                            <td>

                                <a class="media align-items-center" href="{{ route('admin.rental.provider.vehicle.details', $vehicle->id)}}">
                                    <img class="avatar avatar-lg mr-3 onerror-image"
                                    src="{{ $vehicle?->thumbnail_full_url ?? asset('public/assets/admin/img/160x160/img2.jpg') }}"


                                    data-onerror-image="{{asset('public/assets/admin/img/160x160/img2.jpg')}}" alt="{{$vehicle->name}} image">
                                    <div class="media-body">
                                        <h5 class="text-hover-primary mb-0" title="{{ $vehicle['name'] }}">
                                            {{ strlen($vehicle['name']) > 30 ? substr($vehicle['name'], 0, 30).'...' : $vehicle['name'] }}
                                        </h5>
                                    </div>
                                </a>
                            </td>
                            <td>
                                {{$vehicle->vehicle_identities_count ?? 0}}
                            </td>
                            <td>
                                @if($vehicle->provider)
                                {{Str::limit($vehicle->provider->name,20,'...')}}
                                @else
                                {{translate('messages.Provider deleted')}}
                                @endif
                            </td>
                            <td>
                                {{ \App\CentralLogics\Helpers::format_currency($vehicle->hourly_price) }}
                            </td>
                            <td>
                                {{ \App\CentralLogics\Helpers::format_currency($vehicle->distance_price) }}
                            </td>
                            <td>
                                {{ \App\CentralLogics\Helpers::format_currency($vehicle->day_wise_price) }}
                            </td>
                            <td>
                                {{$vehicle->trips_count ?? 0}}
                            </td>
                            <td>
                                {{$vehicle->trip_details_sum_quantity ?? 0}}
                            </td>
                            <td>
                                {{ \App\CentralLogics\Helpers::format_currency($vehicle->trips_sum_price) }}
                            </td>
                            <td>
                                {{ \App\CentralLogics\Helpers::format_currency($vehicle->total_discount) }}
                            </td>
                            <td>
                                {{ $vehicle->trips_count>0? \App\CentralLogics\Helpers::format_currency(($vehicle->trips_sum_price-$vehicle->total_discount)/($vehicle->trip_details_sum_quantity ?? 0) ) :0 }}
                            </td>
                            <td>
                                <div class="rating">
                                    <span><i class="tio-star"></i></span>{{ round($vehicle->avg_rating,1) }} ({{ $vehicle->total_reviews }})
                                </div>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @if(count($vehicles) !== 0)
            <hr>
            @endif
            @if(count($vehicles) === 0)
            <div class="empty--data">
                <img src="{{asset('/public/assets/admin/svg/illustrations/sorry.svg')}}" alt="public">
                <h5>
                    {{translate('No data found')}}
                </h5>
            </div>
            @endif
            </div>
        <div class="page-area">
            {!! $vehicles->links() !!}
        </div>
        </div>
    </div>

    <div id="datatableFilterSidebar" class="filter-drawer sidebar sidebar-bordered sidebar-box-shadow">
        <div class="card card-lg sidebar-card sidebar-footer-fixed">
            @include('partials._filter-drawer-head', [
                'fd_title' => translate('Vehicle filter'),
            ])

            <form class="card-body sidebar-body sidebar-scrollbar" method="get" id="report_filter_form">
                @if(request('search'))
                    <input type="hidden" name="search" value="{{ request('search') }}">
                @endif

                <small class="text-cap mb-3">{{ translate('Zone') }}</small>
                <select name="zone_id" class="form-control js-select2-custom" id="zone">
                    <option value="all">{{ translate('All zones') }}</option>
                    @foreach(\App\CentralLogics\Helpers::zones_dropdown() as $z)
                        <option
                        value="{{$z['id']}}" {{isset($zone) && $zone->id == $z['id']?'selected':''}}>
                        {{$z['name']}}
                        </option>
                    @endforeach
                </select>

                <hr class="my-4">

                <small class="text-cap mb-3">{{ translate('Provider') }}</small>
                <select name="provider_id" id="provider_id" data-get-provider-url="{{route('admin.store.get-providers')}}" data-zone-id="{{ isset($zone) ? $zone->id : '' }}"
                    data-module-id="{{ request('module_id') ?? '' }}"
                    data-placeholder="{{translate('Select provider')}}" class="js-data-example-ajax form-control" >
                    @if(isset($provider))
                        <option value="{{$provider->id}}" selected>{{$provider->name}}</option>
                    @else
                        <option value="all" selected>{{translate('All providers')}}</option>
                    @endif
                </select>

                <hr class="my-4">

                <small class="text-cap mb-3">{{ translate('Category') }}</small>
                <select name="category_id" data-get-category-url="{{route('admin.rental.category.get-categories')}}" data-zone-id="{{ isset($zone) ? $zone->id : '' }}"
                    data-module-id="{{ request('module_id') ?? '' }}"
                    class="js-data-example-ajax form-control" id="category_id">
                    @if(isset($category))
                        <option value="{{$category->id}}" selected>{{$category->name}}</option>
                    @else
                        <option value="all" selected>{{ translate('All categories') }}</option>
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
                            <a class="btn btn-block btn-white" href="{{ request()->fullUrlWithoutQuery(['zone_id', 'provider_id', 'category_id', 'filter', 'from', 'to', 'page']) }}">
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

    <script src="{{asset('public/assets/admin')}}/vendor/chart.js/dist/Chart.min.js"></script>
    <script src="{{asset('public/assets/admin')}}/vendor/chartjs-chart-matrix/dist/chartjs-chart-matrix.min.js"></script>
    <script src="{{asset('public/assets/admin')}}/js/hs.chartjs-matrix.js"></script>
    <script src="{{ asset('public/assets/admin') }}/js/view-pages/admin-reports.js"></script>
    <script src="{{asset('Modules/Rental/public/assets/js/admin/view-pages/vehicle-report.js')}}"></script>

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
