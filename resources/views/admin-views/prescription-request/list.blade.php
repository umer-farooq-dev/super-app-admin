@extends('layouts.admin.app')

@section('title', translate('Prescription Requests'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/view-pages/prescription-request.css') }}?v={{ @filemtime(public_path('assets/admin/css/view-pages/prescription-request.css')) }}">
@endpush

@section('content')
    <div class="content container-fluid">
        <div class="page-header">
            <h1 class="page-header-title">{{ translate('Prescription Requests') }}</h1>
        </div>

        <div class="card" id="admin-prescription-request-list" data-ajax-region data-ajax-url="{{ url()->full() }}" data-ajax-links=".page-link, .list-reset-search" data-ajax-forms=".search-form">
            <div class="card-header py-2 border-0">
                <div class="search--button-wrapper">
                    <h5 class="card-title">
                        {{ translate('messages.Total Requests') }}
                        <span class="badge badge-soft-dark ml-2">{{ $requests->total() }}</span>
                    </h5>
                    <form class="search-form">
                        @foreach (['status', 'order_type', 'zone_id', 'from', 'to'] as $key)
                            @if (($filters[$key] ?? '') !== '')
                                <input type="hidden" name="{{ $key }}" value="{{ $filters[$key] }}">
                            @endif
                        @endforeach
                        <div class="input--group input-group">
                            <input type="search" name="search" class="form-control" maxlength="191" value="{{ $filters['search'] ?? '' }}" placeholder="{{ translate('messages.Search by customer name or phone') }}">
                            <button type="submit" class="btn btn--secondary"><i class="tio-search"></i></button>
                        </div>
                    </form>
                    @if (($filters['search'] ?? '') !== '')
                        <a class="btn btn--primary list-reset-search" href="{{ request()->fullUrlWithoutQuery(['search', 'page']) }}"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</a>
                    @endif
                    <div class="hs-unfold">
                        <a class="btn btn-sm btn-white min-height-40 filter-button-show" href="javascript:" role="button" aria-controls="datatableFilterSidebar">
                            <i class="tio-filter-list mr-1"></i> {{ translate('messages.Filter') }}
                            @if ($filterCount)
                                <span class="badge badge-success badge-pill ml-1">{{ $filterCount }}</span>
                            @endif
                        </a>
                    </div>
                    <div class="hs-unfold">
                        <a class="js-hs-unfold-invoker btn btn-sm btn-white dropdown-toggle min-height-40" href="javascript:" data-hs-unfold-options='{"target": "#rx-export", "type": "css-animation"}'>
                            <i class="tio-download-to mr-1"></i> {{ translate('messages.Export') }}
                        </a>
                        <div id="rx-export" class="hs-unfold-content dropdown-unfold dropdown-menu dropdown-menu-sm-right">
                            <span class="dropdown-header">{{ translate('messages.Download Options') }}</span>
                            <a class="dropdown-item" href="{{ route('admin.prescription-request.export', array_merge(['type' => 'excel'], $filters)) }}">
                                <img class="avatar avatar-xss avatar-4by3 mr-2" src="{{ asset('public/assets/admin/svg/components/excel.svg') }}" alt="">
                                {{ translate('messages.Excel') }}
                            </a>
                            <a class="dropdown-item" href="{{ route('admin.prescription-request.export', array_merge(['type' => 'csv'], $filters)) }}">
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
                            <th class="border-0">{{ translate('messages.Prescription') }}</th>
                            <th class="border-0">{{ translate('messages.Customer') }}</th>
                            <th class="border-0">{{ translate('messages.Request Date') }}</th>
                            <th class="border-0 text-center">{{ translate('messages.Offered By Stores') }}</th>
                            <th class="border-0 text-center">{{ translate('messages.Status') }}</th>
                            <th class="border-0 text-center">{{ translate('messages.Action') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($requests as $key => $prescriptionRequest)
                            <tr>
                                <td>{{ $key + $requests->firstItem() }}</td>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        @foreach (array_slice($prescriptionRequest->imageUrls(), 0, 2) as $image)
                                            <img class="rx-thumb" src="{{ $image }}" alt="">
                                        @endforeach
                                        @if (count($prescriptionRequest->images ?? []) > 2)
                                            <span class="font-weight-semibold">+{{ count($prescriptionRequest->images) - 2 }}</span>
                                        @endif
                                    </div>
                                </td>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <img class="rx-avatar" src="{{ $prescriptionRequest->customer?->image_full_url ?? asset('public/assets/admin/img/160x160/img1.jpg') }}" alt="">
                                        <div class="rx-customer">
                                            <div class="text-title line--limit-1 rx-customer-name" title="{{ trim(($prescriptionRequest->customer?->f_name ?? '').' '.($prescriptionRequest->customer?->l_name ?? '')) }}">{{ trim(($prescriptionRequest->customer?->f_name ?? '').' '.($prescriptionRequest->customer?->l_name ?? '')) }}</div>
                                            <div class="fs-12 line--limit-1 rx-customer-name">{{ $prescriptionRequest->customer?->phone }}</div>
                                        </div>
                                    </div>
                                </td>
                                <td>{{ \App\CentralLogics\Helpers::date_format($prescriptionRequest->created_at) }}</td>
                                <td class="text-center">{{ $prescriptionRequest->offers_count }}</td>
                                <td class="text-center">@include('vendor-views.prescription-request.partials._status-badge', ['status' => $prescriptionRequest->status])</td>
                                <td>
                                    <div class="btn--container justify-content-center">
                                        <a class="btn action-btn btn--primary btn-outline-primary rx-offcanvas-open" href="javascript:" data-url="{{ route('admin.prescription-request.show', [$prescriptionRequest->id]) }}" title="{{ translate('messages.View') }}"><i class="tio-invisible"></i></a>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if (count($requests) !== 0)
                <div class="page-area px-4 pb-3">{!! $requests->links() !!}</div>
            @else
                <div class="empty--data">
                    <img src="{{ asset('public/assets/admin/svg/illustrations/sorry.svg') }}" alt="">
                    <h5>{{ translate('messages.No data found') }}</h5>
                </div>
            @endif
        </div>
    </div>

    <div id="rx-offcanvas" class="custom-offcanvas d-flex flex-column justify-content-between">
        <div id="rx-offcanvas-body" class="h-100 overflow-auto"></div>
    </div>
    <div id="offcanvasOverlay" class="offcanvas-overlay"></div>

    @include('admin-views.prescription-request.partials._filter-drawer')
@endsection

@push('script_2')
    <script src="{{ asset('public/assets/admin/js/view-pages/prescription-request.js') }}?v={{ @filemtime(public_path('assets/admin/js/view-pages/prescription-request.js')) }}"></script>
@endpush
