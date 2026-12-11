@extends('layouts.admin.app')

@section('title', translate('Vehicle list'))


@section('content')
    <div class="content container-fluid">
        <div class="page-header">
            <div class="d-flex justify-content-between flex-wrap gap-3">
                <div>
                    <h1 class="page-header-title text-break">
                        <span class="page-header-icon">
                            <img src="{{ asset('public/assets/admin/img/outline/vehicle.svg') }}" alt="">
                        </span>
                        <span>{{ translate('Vehicle list') }}</span>
                    </h1>
                </div>
            </div>
        </div>

        <div class="card mb-20">
            <div class="card-header border-0 pb-0">
                <h5 class="card-title text--title">{{ translate('messages.Filter data') }}</h5>
            </div>
            <div class="card-body">
                <form action="{{ url()->current() }}" method="get">
                    {{-- Search, sort and page size stay while the filters change. --}}
                    @foreach (request()->only(['search', 'sort', 'direction', 'per_page']) as $key => $value)
                        @if (is_scalar($value) && $value !== '')
                            <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                        @endif
                    @endforeach
                    <div class="bg--secondary rounded p-20 mobile-space-0">
                    <div class="row g-3">
                        <div class="col-sm-6 col-md-4">
                            <div class="select-item">
                                <label for="brand-select" class="input-label">{{ translate('messages.Brand') }}</label>
                                <select id="brand-select" class="select-30 js-data-example-ajax form-control opacity-70"
                                        name="brand_id">
                                    <option value="" selected disabled>{{ translate('messages.Select vehicle brand') }}
                                    </option>
                                    @foreach($brands as $brand)
                                        <option  value="{{ $brand->id }}" {{request()->brand_id == $brand->id ? 'selected' : ''}}>{{ $brand->name}}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="col-sm-6 col-md-4">
                            <div class="select-item">
                                <label for="category-select" class="input-label">{{ translate('messages.Category') }}</label>
                                <select id="category-select" class="js-data-example-ajax form-control opacity-70"
                                        name="category_id">
                                    <option value="" selected disabled>{{ translate('messages.Select vehicle category') }}
                                    </option>
                                    @foreach($categories as $category)
                                        <option value="{{ $category->id }}" {{request()->category_id == $category->id ? 'selected' : ''}}>{{ $category->name}}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="col-sm-6 col-md-4">
                            <div class="select-item">
                                <label for="type-select" class="input-label">{{ translate('Type') }}</label>
                                <select id="type-select" class="js-data-example-ajax form-control opacity-70"
                                        name="vehicle_type">
                                    <option value="" selected disabled>
                                        {{ translate('messages.Select vehicle type') }}
                                    </option>
                                    <option value="family" {{request()->vehicle_type == 'family' ? 'selected' : ''}}>{{ translate('messages.family') }}</option>
                                    <option value="luxury" {{request()->vehicle_type == 'luxury' ? 'selected' : ''}}>{{ translate('messages.Luxury') }}</option>
                                    <option value="affordable" {{request()->vehicle_type == 'affordable' ? 'selected' : ''}}>{{ translate('messages.Affordable') }}</option>
                                    <option value="executives" {{request()->vehicle_type == 'executives' ? 'selected' : ''}}>{{ translate('messages.Executives') }}</option>
                                    <option value="compact" {{request()->vehicle_type == 'compact' ? 'selected' : ''}}>{{ translate('messages.Compact') }}</option>
                                    <option value="full_size" {{request()->vehicle_type == 'full_size' ? 'selected' : ''}}>{{ translate('messages.Full-Size') }}</option>
                                </select>
                            </div>
                        </div>
                    </div>
                    </div>
                    <div class="row">
                        <div class="col-12">
                            <div class="btn--container justify-content-end mt-3">
                                {{-- Back to the unfiltered list (a form reset would only restore the submitted values). --}}
                                <a href="{{ url()->current() }}" id="reset_btn"
                                   class="btn btn--reset min-w-120px"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</a>
                                <button type="submit"
                                        class="btn btn--primary min-w-120px"><i class="tio-filter-list"></i> {{ translate('messages.Filter') }}</button>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-header py-2">
                <div class="search--button-wrapper">
                    <h5 class="card-title text--title">
                        {{ translate('Total vehicles') }}
                        <span class="badge badge-soft-dark ml-2 rounded-circle" id="itemCount">{{ $vehicles->total() }}</span>
                    </h5>
                    <form class="search-form flex-grow-1 max-w-353px">
                        @foreach (request()->only(['brand_id', 'category_id', 'vehicle_type', 'sort', 'direction', 'per_page']) as $key => $value)
                            @if (is_scalar($value) && $value !== '')
                                <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                            @endif
                        @endforeach
                        <div class="input-group input--group">
                            <input id="datatableSearch_" type="search" value="{{ request()?->search ?? null }}"
                                   name="search" class="form-control"
                                   placeholder="{{ translate('Search by name or owner information') }}"
                                   aria-label="{{ translate('Search by name or owner information') }}">
                            <button type="submit" class="btn btn--secondary bg--primary"><i
                                    class="tio-search"></i></button>

                        </div>
                    </form>
                    @if (request()->input('search'))
                        <button type="reset" class="btn btn--primary ml-2 location-reload-to-base"
                                data-url="{{ url()->full() }}"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</button>
                    @endif


                    <div class="hs-unfold mr-2">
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
                               href="{{ route('admin.rental.provider.vehicle.export', ['type' => 'excel', request()->getQueryString()]) }}">
                                <img class="avatar avatar-xss avatar-4by3 mr-2"
                                     src="{{ asset('public/assets/admin') }}/svg/components/excel.svg"
                                     alt="Image Description">
                                Excel
                            </a>
                            <a id="export-csv" class="dropdown-item"
                               href="{{ route('admin.rental.provider.vehicle.export', ['type' => 'csv', request()->getQueryString()]) }}">
                                <img class="avatar avatar-xss avatar-4by3 mr-2"
                                     src="{{ asset('public/assets/admin') }}/svg/components/placeholder-csv-format.svg"
                                     alt="Image Description">
                                CSV
                            </a>

                        </div>
                    </div>
                    <a class="btn btn--primary font-weight-bold float-right mr-2 mb-0"
                       href="{{ route('admin.rental.provider.vehicle.create') }}"><i class="tio-add-circle"></i> {{ translate('messages.New vehicle') }}
                    </a>
                </div>
            </div>

            <div class="table-responsive datatable-custom">
                <table id="columnSearchDatatable"
                       class="table table-borderless table-thead-bordered table-nowrap table-align-middle card-table table--sticky-actions"
                       data-hs-datatables-options='{
                        "order": [],
                        "orderCellsTop": true,
                        "paging":false

                    }'>
                    <thead class="thead-light">
                    <tr>
                        <th class="border-0">{{ translate('SL') }}</th>
                        @foreach ([
                            'name' => translate('Vehicle information'), 'provider' => translate('messages.Vendor info'),
                            'category' => translate('messages.Category'), 'brand' => translate('messages.Brand'),
                            'total_trip' => translate('Total trip'), 'fare' => translate('Trip fare'),
                            'new_tag' => translate('New tag'), 'status' => translate('messages.Status'),
                        ] as $column => $title)
                            <th class="border-0 {{ in_array($column, ['new_tag', 'status'], true) ? 'text-center' : '' }}">
                                {{-- Trip fare is worked out per vehicle (lowest bookable rate after discount), so it doesn't sort. --}}
                                @if (in_array($column, \Modules\Rental\Services\Vehicle\VehicleService::PANEL_SORTABLE, true))
                                    @php($sorted = request('sort') === $column)
                                    @php($nextDirection = $sorted && request('direction') !== 'desc' ? 'desc' : 'asc')
                                    <a href="{{ request()->fullUrlWithQuery(['sort' => $column, 'direction' => $nextDirection, 'page' => null]) }}"
                                       class="d-inline-flex align-items-center gap-1 text-title" title="{{ translate('messages.Sort') }}">
                                        {{ $title }}
                                        <i class="{{ $sorted ? (request('direction') === 'desc' ? 'tio-arrow-downward' : 'tio-arrow-upward') : 'tio-arrow-upward opacity-50' }} fs-12"></i>
                                    </a>
                                @else
                                    {{ $title }}
                                @endif
                            </th>
                        @endforeach
                        <th class="text-center border-0">{{ translate('messages.Action') }}</th>
                    </tr>
                    </thead>

                    <tbody id="set-rows">
                    @foreach($vehicles as $key => $vehicle)
                        <tr>
                            <td>{{$key+$vehicles->firstItem()}}</td>
                            <td>
                                <div class="text--title">
                                    <a href="{{ route('admin.rental.provider.vehicle.details', $vehicle->id)}}?vehicle_list=true" class="font-medium">
                                        {{ $vehicle->name }}
                                    </a>
                                    <div class="opacity-lg">
                                        {{ $vehicle->model }}
                                    </div>
                                </div>
                            </td>
                            <td>
                                <div class="text--title">
                                    <a href="{{ route('admin.rental.provider.details', $vehicle->provider_id)}}" class="font-medium">
                                        {{ $vehicle?->provider?->name ?? translate('No data found') }}
                                    </a>
                                    <div class="opacity-lg">
                                        {{ $vehicle?->provider?->phone }}
                                    </div>
                                </div>
                            </td>
                            <td>
                                <div class="text--title font-medium">
                                    {{ $vehicle?->category?->name }}
                                </div>
                            </td>
                            <td>
                                <div class="text--title font-medium">
                                    {{ $vehicle?->brand?->name }}
                                </div>
                            </td>
                            <td>
                                <div class="text--title font-medium">
                                    {{ $vehicle->total_trip }}
                                </div>
                            </td>
                            <td>
                                <div class="text--title">
                                    @include('rental::shared._vehicle-rates', ['vehicle' => $vehicle, 'compact' => true])
                                </div>
                            </td>
                            <td>
                                <div class="d-flex justify-content-center">
                                    <label class="toggle-switch toggle-switch-sm" for="stocksCheckboxNew{{$vehicle->id}}">
                                        <input type="checkbox" data-url="{{route('admin.rental.provider.vehicle.new-tag',[$vehicle['id'],$vehicle->new_tag?0:1])}}"
                                               class="toggle-switch-input redirect-url" id="stocksCheckboxNew{{$vehicle->id}}" {{$vehicle->new_tag?'checked':''}}>
                                        <span class="toggle-switch-label">
                                                <span class="toggle-switch-indicator"></span>
                                            </span>
                                    </label>
                                </div>
                            </td>
                            <td>
                                <div class="d-flex justify-content-center">
                                    <label class="toggle-switch toggle-switch-sm" for="stocksCheckbox{{$vehicle->id}}">
                                        <input type="checkbox" @include('rental::shared._vehicle-confirm-attrs', ['kind' => 'status', 'vehicle' => $vehicle])
                                               class="toggle-switch-input js-vehicle-confirm" id="stocksCheckbox{{$vehicle->id}}" {{$vehicle->status?'checked':''}}>
                                        <span class="toggle-switch-label">
                                                <span class="toggle-switch-indicator"></span>
                                            </span>
                                    </label>
                                </div>
                            </td>
                            <td>
                                <div class="btn--container justify-content-center">
                                    <a class="btn action-btn action-btn--view" href="{{ route('admin.rental.provider.vehicle.details', $vehicle->id)}}?vehicle_list=true"
                                       title="{{ translate('messages.View') }}"><i class="tio-visible-outlined"></i>
                                    </a>
                                    <a class="btn action-btn action-btn--edit" href="{{ route('admin.rental.provider.vehicle.edit', $vehicle->id)}}"
                                       title="{{ translate('messages.Edit vehicle') }}"><i class="tio-edit"></i>
                                    </a>
                                    <a class="btn action-btn action-btn--delete js-vehicle-confirm-link" href="javascript:"
                                       @include('rental::shared._vehicle-confirm-attrs', ['kind' => 'delete', 'vehicle' => $vehicle]) title="{{translate('messages.Delete vehicle')}}"><i
                                            class="tio-delete-outlined"></i>
                                    </a>

                                </div>
                                <form action="{{route('admin.rental.provider.vehicle.delete',[$vehicle['id']])}}" method="post" id="vehicle-{{$vehicle->id}}">
                                    @csrf @method('delete')
                                </form>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>

            </div>
            @if(count($vehicles) !== 0)
                <div class="page-area">
                    {!! $vehicles->withQueryString()->links() !!}
                </div>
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
    </div>
    @include('rental::shared._pickup-zone-prompt')
    @include('rental::shared._vehicle-confirm-modal')
@endsection


@push('script_2')
<script src="{{ asset('Modules/Rental/public/assets/js/admin/view-pages/vehicle-list.js') }}"></script>
@endpush
