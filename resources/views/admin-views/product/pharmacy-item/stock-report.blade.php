@extends('layouts.admin.app')

@section('title', translate('Low Stock List'))

@section('content')
    <div class="content container-fluid">
        <div class="page-header">
            <h1 class="page-header-title">
                <span class="page-header-icon">
                    <img src="{{ asset('public/assets/admin/img/outline/report.svg') }}" alt="">
                </span>
                <span>
                    {{ translate('Low Stock List') }}
                    <span class="badge badge-soft-secondary">{{ $storeItems->total() }}</span>
                </span>
            </h1>
        </div>

        <div class="card">
            <div class="card-header border-0 py-2">
                <div class="search--button-wrapper justify-content-end">
                    <form class="search-form mr-auto">
                        @foreach (request()->only(['zone_id', 'store_id']) as $name => $value)
                            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                        @endforeach
                        <div class="input-group input--group">
                            <input type="search" name="search" class="form-control" maxlength="191"
                                placeholder="{{ translate('messages.Ex') }} : {{ translate('messages.Search by item name') }}"
                                value="{{ request()->query('search') }}">
                            <button type="submit" class="btn btn--secondary"><i class="tio-search"></i></button>
                        </div>
                    </form>
                    @if (request()->query('search'))
                        <a class="btn btn--primary" href="{{ request()->fullUrlWithoutQuery(['search', 'page']) }}"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</a>
                    @endif
                    <div class="min--200">
                        <select class="form-control js-select2-custom set-filter" data-url="{{ url()->full() }}" data-filter="zone_id">
                            <option value="all">{{ translate('messages.All Zones') }}</option>
                            @foreach ($zones as $zoneOption)
                                <option value="{{ $zoneOption['id'] }}" {{ $zone?->id == $zoneOption['id'] ? 'selected' : '' }}>{{ $zoneOption['name'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="min--200">
                        <select class="form-control set-filter pharmacy-store-filter" data-url="{{ url()->full() }}" data-filter="store_id"
                            data-stores-url="{{ route('admin.store.get-stores') }}"
                            data-module-id="{{ \Illuminate\Support\Facades\Config::get('module.current_module_id') }}"
                            data-zone-id="{{ $zone?->id }}"
                            data-placeholder="{{ translate('messages.Select Store') }}">
                            @if ($store)
                                <option value="{{ $store->id }}" selected>{{ $store->name }}</option>
                            @else
                                <option value="all" selected>{{ translate('messages.All Stores') }}</option>
                            @endif
                        </select>
                    </div>
                    <div class="hs-unfold">
                        <a class="js-hs-unfold-invoker btn btn-sm btn-white dropdown-toggle min-height-40" href="javascript:;"
                            data-hs-unfold-options='{"target": "#pharmacyStockExportDropdown","type": "css-animation"}'>
                            <i class="tio-download-to mr-1"></i> {{ translate('messages.Export') }}
                        </a>
                        <div id="pharmacyStockExportDropdown" class="hs-unfold-content dropdown-unfold dropdown-menu dropdown-menu-sm-right">
                            <span class="dropdown-header">{{ translate('messages.Download Options') }}</span>
                            <a class="dropdown-item" href="{{ route('admin.transactions.report.stock-wise-report-export', array_merge(request()->query(), ['type' => 'excel'])) }}">
                                <img class="avatar avatar-xss avatar-4by3 mr-2" src="{{ asset('public/assets/admin/svg/components/excel.svg') }}" alt="">
                                {{ translate('messages.Excel') }}
                            </a>
                            <a class="dropdown-item" href="{{ route('admin.transactions.report.stock-wise-report-export', array_merge(request()->query(), ['type' => 'csv'])) }}">
                                <img class="avatar avatar-xss avatar-4by3 mr-2" src="{{ asset('public/assets/admin/svg/components/placeholder-csv-format.svg') }}" alt="">
                                {{ translate('messages.CSV') }}
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <div class="table-responsive datatable-custom">
                <table class="table table-borderless table-thead-bordered table-nowrap table-align-middle card-table">
                    <thead class="thead-light">
                        <tr>
                            <th class="border-0">{{ translate('messages.SL') }}</th>
                            <th class="border-0">{{ translate('messages.Item') }}</th>
                            <th class="border-0">{{ translate('messages.Store') }}</th>
                            <th class="border-0">{{ translate('messages.Zone') }}</th>
                            <th class="border-0">{{ translate('Current Stock') }}</th>
                            <th class="border-0 text-center">{{ translate('messages.Action') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($storeItems as $key => $storeItem)
                            @include('admin-views.product.pharmacy-item.partials._stock-row', ['serial' => $key + $storeItems->firstItem()])
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if (count($storeItems) !== 0)
                <div class="page-area px-4 pb-3">
                    {!! $storeItems->links() !!}
                </div>
            @else
                <div class="empty--data">
                    <img src="{{ asset('public/assets/admin/svg/illustrations/sorry.svg') }}" alt="">
                    <h5>{{ translate('messages.No data found') }}</h5>
                </div>
            @endif
        </div>
    </div>

    <div class="modal fade" id="pharmacy-stock-modal">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content" id="pharmacy-stock-modal-content"></div>
        </div>
    </div>
@endsection

@push('script_2')
    <script src="{{ asset('public/assets/admin/js/view-pages/pharmacy-item-list.js') }}?v={{ @filemtime(public_path('assets/admin/js/view-pages/pharmacy-item-list.js')) }}"></script>
@endpush
