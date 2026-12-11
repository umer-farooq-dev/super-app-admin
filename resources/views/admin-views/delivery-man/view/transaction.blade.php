@extends('layouts.admin.app')

@section('title', translate('Deliveryman preview'))

@push('css_or_js')

@endpush

@section('content')
    <div class="content container-fluid">
        @include('admin-views.delivery-man.partials._page_header')

        <div class="card mb-3 mb-lg-5">
            <div class="card-header flex-wrap pt-3 pb-0 border-0 gap-2">
                <div class="search--button-wrapper">
                    <h4 class="card-title fs-16 text-dark">{{ translate('Order transactions')}}</h4>
                    <form class="search-form min--260">
                        <div class="input-group input--group">
                            <input id="datatableSearch_" type="search" name="search" class="form-control h--40px text-muted"
                                placeholder="{{ translate('Search by order ID') }}" value="{{ request()->search }}"
                                aria-label="Search" tabindex="1">

                            <button type="submit" class="btn btn--secondary bg-modal-btn"><i
                                    class="tio-search text-muted"></i></button>
                        </div>
                    </form>
                    <button type="button"
                        class="btn btn-sm btn-white min-height-40 offcanvas-trigger position-relative"
                        data-target="#transaction__list">
                        <i class="tio-tune-horizontal"></i>
                        {{ translate('messages.Filter') }}
                        @if(request()->input('date_range') && request()->input('date_range') != 'all_time')
                            <span class="badge-danger rounded-circle position-absolute"
                                style="top: -3px; right: -3px; width: 10px; height: 10px; padding: 0;"></span>
                        @endif
                    </button>
                </div>
                <div class="hs-unfold mr-2">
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
                        <a id="export-excel" class="dropdown-item"
                            href="{{route('admin.users.delivery-man.earning-export', ['type' => 'excel', 'id' => $deliveryMan->id, request()->getQueryString()])}}">
                            <img class="avatar avatar-xss avatar-4by3 mr-2"
                                src="{{ asset('public/assets/admin') }}/svg/components/excel.svg" alt="Image Description">
                            Excel
                        </a>
                        <a id="export-csv" class="dropdown-item"
                            href="{{route('admin.users.delivery-man.earning-export', ['type' => 'csv', 'id' => $deliveryMan->id, request()->getQueryString()])}}">
                            <img class="avatar avatar-xss avatar-4by3 mr-2"
                                src="{{ asset('public/assets/admin') }}/svg/components/placeholder-csv-format.svg"
                                alt="Image Description">
                            CSV
                        </a>
                    </div>
                </div>
            </div>
            <div class="p-xxl-20 p-3">
                <div class="shadow-sm rounded">
                    <div class="card-body p-0">
                        @php($collected_by_labels = ['admin' => translate('Admin'), 'store' => translate('Store'), 'deliveryman' => translate('Deliveryman')])
                        <div class="table-responsive datatable-custom">
                            <table class="table table-borderless table-thead-bordered table-nowrap table-align-middle card-table">
                                <thead class="thead-light">
                                    <tr>
                                        <th class="border-0">{{ translate('messages.Order ID') }}</th>
                                        <th class="border-0">{{ translate('messages.Date') }}</th>
                                        <th class="border-0">{{ translate('Payment') }}</th>
                                        <th class="border-0 col--numeric">{{ translate('Order amount') }}</th>
                                        <th class="border-0 col--numeric">{{ translate('messages.Delivery fee earned') }}</th>
                                        <th class="border-0 col--numeric">{{ translate('Delivery tips') }}</th>
                                        <th class="border-0 col--numeric">{{ translate('Total earned') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($digital_transaction as $dt)
                                        @php($refunded = in_array($dt->status, ['refunded_with_delivery_charge', 'refunded_without_delivery_charge'], true))
                                        <tr>
                                            <td>
                                                @if($dt->order)
                                                    <a class="d-block text-title font-semibold text-hover-primary" href="{{ route($dt->order->order_type == 'parcel' ? 'admin.parcel.order.details' : 'admin.order.details', [$dt->order_id, 'module_id' => $dt->order->module_id]) }}">#{{ $dt->order_id }}</a>
                                                @else
                                                    <span class="d-block text-title font-semibold">#{{ $dt->order_id }}</span>
                                                @endif
                                                @if($refunded)
                                                    <span class="cell-chips d-block mt-1"><span class="cell-chip">{{ translate('Refunded') }}</span></span>
                                                @elseif($dt->order?->order_type == 'parcel')
                                                    <span class="d-block fs-12 text-muted">{{ translate('Parcel') }}</span>
                                                @endif
                                            </td>
                                            <td data-order="{{ $dt->created_at }}">
                                                <span class="table-when">
                                                    <span class="table-when__day">{{ \App\CentralLogics\Helpers::date_format($dt->created_at) }}</span>
                                                    <span class="table-when__ago">{{ \App\CentralLogics\Helpers::time_format($dt->created_at) }}</span>
                                                </span>
                                            </td>
                                            <td>
                                                <span class="d-block text-title">{{ $dt->order ? payment_method_label($dt->order->payment_method) : translate('messages.N/A') }}</span>
                                                <span class="d-block fs-12 text-muted">
                                                    {{ translate('Collected by') }}: {{ $collected_by_labels[$dt->received_by] ?? translate('Admin') }}
                                                </span>
                                            </td>
                                            <td class="col--numeric">{{ \App\CentralLogics\Helpers::format_currency($dt->order_amount) }}</td>
                                            <td class="col--numeric">{{ \App\CentralLogics\Helpers::format_currency($dt->original_delivery_charge) }}</td>
                                            <td class="col--numeric">{{ \App\CentralLogics\Helpers::format_currency($dt->dm_tips) }}</td>
                                            <td class="col--numeric">
                                                <span class="font-semibold text-title">{{ \App\CentralLogics\Helpers::format_currency($dt->original_delivery_charge + $dt->dm_tips) }}</span>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                    @if(count($digital_transaction) !== 0)
                    <hr>
                    @endif
                    <div class="page-area">
                        {!! $digital_transaction->withQueryString()->links() !!}
                    </div>
                    @if (count($digital_transaction) === 0)
                            <div class="empty--data">
                                <img src="{{ asset('/public/assets/admin/svg/illustrations/sorry.svg') }}"
                                    alt="public">
                                <h5>
                                    {{ translate('No data found') }}
                                </h5>
                            </div>
                        @endif
                </div>
            </div>
        </div>
    </div>


    <div id="offcanvasOverlay" class="offcanvas-overlay"></div>
    <div id="transaction__list" class="custom-offcanvas d-flex flex-column justify-content-between">
        <div>
            <form
                action="{{ route('admin.users.delivery-man.preview', ['id' => $deliveryMan->id, 'tab' => 'transaction']) }}"
                method="get">
                <div
                    class="custom-offcanvas-header bg--secondary d-flex justify-content-between align-items-center px-3 py-3">
                    <h3 class="mb-0">{{ translate('messages.Filter') }}</h2>
                        <button type="button"
                            class="btn-close w-25px h-25px border rounded-circle d-center bg--secondary text-dark offcanvas-close fz-15px p-0"
                            aria-label="Close">&times;</button>
                </div>
                <div class="custom-offcanvas-body p-20">
                    @include('admin-views.partials._date-range')
                </div>
        </div>
        <div class="offcanvas-footer p-3 d-flex align-items-center justify-content-center gap-3">
            <button type="reset" class="btn w-100 btn--reset h--40px redirect-url"
                data-url="{{ route('admin.users.delivery-man.preview', ['id' => $deliveryMan->id, 'tab' => 'transaction']) }}"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</button>
            <button type="submit" class="btn w-100 btn--primary h--40px"><i class="tio-filter-list"></i> {{ translate('messages.Filter') }}</button>
        </div>
        </form>
    </div>
@endsection

