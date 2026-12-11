@extends('layouts.admin.app')

@section('title',translate('Deliveryman'))

@push('css_or_js')
    <meta name="csrf-token" content="{{ csrf_token() }}">
@endpush

@section('content')
    @php($deliveryman_filters = array_filter(request()->only(['filter', 'job_type', 'zone_id']), fn ($value) => !in_array($value, [null, '', 'all'], true)))
    <div class="content container-fluid">
        <div class="page-header">
            <h1 class="page-header-title">
                <span class="page-header-icon">
                    <img src="{{asset('public/assets/admin/img/outline/delivery-man.svg')}}" alt="">
                </span>
                <span>{{translate('Deliveryman')}}<span class="badge badge-soft-dark ml-2" id="itemCount">{{ $deliveryMen->total() }}</span></span>
            </h1>
        </div>
        <div class="card">
            <div class="card-header py-2 border-0">
                <div class="search--button-wrapper justify-content-end">
                    <form class="search-form mr-auto">
                        @foreach($deliveryman_filters as $name => $value)
                            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                        @endforeach
                        <div class="input-group input--group">
                            <input id="datatableSearch_" type="search" name="search" class="form-control h--45px"
                            placeholder="{{translate('Ex') . ': ' . translate('Deliveryman name, email or phone')}}" value="{{ request()->input('search') }}" aria-label="Search" required>
                            <button type="submit" class="btn btn--secondary h--45px"><i class="tio-search"></i></button>
                        </div>
                    </form>
                    @if(request()->input('search'))
                    <a class="btn btn--primary ml-2" href="{{ request()->fullUrlWithoutQuery(['search', 'page']) }}"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</a>
                    @endif

                    <div class="hs-unfold mr-2">
                        <a class="btn btn-sm btn-white min-height-40 filter-button-show" href="javascript:;"
                           role="button" aria-expanded="false" aria-controls="datatableFilterSidebar">
                            <i class="tio-filter-list mr-1"></i> {{ translate('messages.Filter') }}
                            @if(count($deliveryman_filters))
                                <span class="badge badge-success badge-pill ml-1">{{ count($deliveryman_filters) }}</span>
                            @endif
                        </a>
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
                            <a id="export-excel" class="dropdown-item" href="{{route('admin.users.delivery-man.export', array_merge(request()->query(), ['type' => 'excel']))}}">
                                <img class="avatar avatar-xss avatar-4by3 mr-2"
                                    src="{{ asset('public/assets/admin') }}/svg/components/excel.svg"
                                    alt="Image Description">
                                Excel
                            </a>
                            <a id="export-csv" class="dropdown-item" href="{{route('admin.users.delivery-man.export', array_merge(request()->query(), ['type' => 'csv']))}}">
                                <img class="avatar avatar-xss avatar-4by3 mr-2"
                                    src="{{ asset('public/assets/admin') }}/svg/components/placeholder-csv-format.svg"
                                    alt="Image Description">
                                CSV
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <div class="table-responsive datatable-custom">
                <table class="table table-borderless table-thead-bordered table-nowrap table-align-middle card-table table--sticky-actions">
                    <thead class="thead-light">
                    <tr>
                        <th class="border-0">{{ translate('Deliveryman') }}</th>
                        <th class="border-0">{{ translate('Contact information') }}</th>
                        <th class="border-0">{{ translate('messages.Zone') }}</th>
                        <th class="border-0 col--numeric">{{ translate('Orders') }}</th>
                        <th class="border-0">{{ translate('Wallet') }}</th>
                        <th class="border-0">{{ translate('messages.Availability status') }}</th>
                        <th class="border-0">{{ translate('messages.Status') }}</th>
                        <th class="border-0 text-center">{{ translate('messages.Action') }}</th>
                    </tr>
                    </thead>

                    <tbody id="set-rows">
                    @foreach($deliveryMen as $dm)
                        @php($dm_rating = $dm->rating->first())
                        <tr>
                            <td>
                                <a class="table-rest-info max-w-400px min-w-220" href="{{ route('admin.users.delivery-man.preview', [$dm['id']]) }}">
                                    <img class="onerror-image" data-onerror-image="{{ asset('public/assets/admin/img/160x160/img1.jpg') }}"
                                    src="{{ $dm['image_full_url'] }}"
                                    alt="{{ $dm['f_name'] }} {{ $dm['l_name'] }}">
                                    <div class="info">
                                        <h5 class="text-hover-primary line--limit-2 text-wrap mb-0">{{ $dm['f_name'] . ' ' . $dm['l_name'] }}</h5>
                                        <span class="d-block fs-12 text-muted">
                                            <span class="rating"><i class="tio-star"></i> {{ $dm_rating ? number_format($dm_rating->average, 1) : '0.0' }}</span>
                                            ({{ $dm_rating->rating_count ?? 0 }})
                                            · ID #{{ $dm->id }}
                                        </span>
                                    </div>
                                </a>
                            </td>
                            <td>
                                <a class="d-block text-title deco-none" href="tel:{{ $dm['phone'] }}">{{ $dm['phone'] }}</a>
                                @if($dm['email'])
                                    <a class="d-block fs-12 text-muted deco-none max-w-200px text-truncate" href="mailto:{{ $dm['email'] }}" title="{{ $dm['email'] }}">{{ $dm['email'] }}</a>
                                @endif
                            </td>
                            <td>
                                <span class="d-block text-title">{{ $dm->zone ? $dm->zone->name : translate('messages.Zone deleted') }}</span>
                                <span class="d-block fs-12 text-muted">
                                    {{ $dm->earning ? translate('Freelancer') : translate('Salary based') }}@if($dm->vehicle) · {{ $dm->vehicle->type }}@endif
                                </span>
                            </td>
                            <td class="col--numeric" data-order="{{ $dm->order_transaction_count }}">
                                <a class="d-block text-title font-semibold deco-none" href="{{ route('admin.users.delivery-man.preview', ['id' => $dm['id'], 'tab' => 'transaction']) }}">{{ $dm->order_transaction_count }}</a>
                                <span class="d-block fs-12 text-muted">{{ translate('Assigned now') }}: {{ $dm->current_orders }}</span>
                            </td>
                            <td>
                                <div class="table-lines">
                                    <span class="table-lines__line">{{ translate('messages.Total earning') }}: <span class="table-lines__value">{{ \App\CentralLogics\Helpers::format_currency($dm->wallet?->total_earning ?? 0) }}</span></span>
                                    <span class="table-lines__line">{{ translate('Cash in hand') }}: <span class="table-lines__value">{{ \App\CentralLogics\Helpers::format_currency($dm->wallet?->collected_cash ?? 0) }}</span></span>
                                </div>
                            </td>
                            <td>
                                @if($dm->active)
                                    <span class="badge badge-soft-success">{{ translate('messages.online') }}</span>
                                @else
                                    <span class="badge badge-soft-secondary">{{ translate('messages.offline') }}</span>
                                @endif
                            </td>
                            <td>
                                @if($dm->status == 1)
                                    <span class="badge badge-soft-info">{{ translate('messages.Active') }}</span>
                                @else
                                    <span class="badge badge-soft-danger">{{ translate('messages.suspended') }}</span>
                                @endif
                            </td>
                            <td>
                                <div class="btn--container justify-content-center">
                                    <a class="btn action-btn action-btn--view" href="{{ route('admin.users.delivery-man.preview', [$dm['id']]) }}" title="{{ translate('messages.View') }}"><i class="tio-visible-outlined"></i></a>
                                    <a class="btn action-btn action-btn--edit" href="{{ route('admin.users.delivery-man.edit', [$dm['id']]) }}" title="{{ translate('Edit') }}"><i class="tio-edit"></i></a>
                                    <a class="btn action-btn action-btn--delete form-alert" href="javascript:" data-id="delivery-man-{{ $dm['id'] }}" data-message="{{ translate('Want to remove this deliveryman?') }}" title="{{ translate('messages.Delete') }}"><i class="tio-delete-outlined"></i></a>
                                </div>
                                <form action="{{ route('admin.users.delivery-man.delete', [$dm['id']]) }}" method="post" id="delivery-man-{{ $dm['id'] }}" class="d-none">
                                    @csrf @method('delete')
                                </form>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
                @if(count($deliveryMen) !== 0)
                <hr>
                @endif
                <div class="page-area">
                    {!! $deliveryMen->links() !!}
                </div>
                @if(count($deliveryMen) === 0)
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
                'fd_title' => translate('Deliveryman filter'),
            ])

            <form class="card-body sidebar-body sidebar-scrollbar" method="get" id="deliveryman_filter_form">
                @if(request('search'))
                    <input type="hidden" name="search" value="{{ request('search') }}">
                @endif

                <small class="text-cap mb-3">{{ translate('Type') }}</small>
                <select name="filter" class="form-control js-select2-custom">
                    <option value="all">{{ translate('All types') }}</option>
                    <option value="active" {{ request('filter') === 'active' ? 'selected' : '' }}>{{ translate('Online') }}</option>
                    <option value="inactive" {{ request('filter') === 'inactive' ? 'selected' : '' }}>{{ translate('Offline') }}</option>
                    <option value="blocked" {{ request('filter') === 'blocked' ? 'selected' : '' }}>{{ translate('Suspended') }}</option>
                </select>

                <hr class="my-4">

                <small class="text-cap mb-3">{{ translate('Job type') }}</small>
                <select name="job_type" class="form-control js-select2-custom">
                    <option value="all">{{ translate('All job types') }}</option>
                    <option value="freelancer" {{ request('job_type') === 'freelancer' ? 'selected' : '' }}>{{ translate('Freelancer') }}</option>
                    <option value="salary_base" {{ request('job_type') === 'salary_base' ? 'selected' : '' }}>{{ translate('Salary based') }}</option>
                </select>

                @if(!auth('admin')?->user()?->zone_id)
                    <hr class="my-4">

                    <small class="text-cap mb-3">{{ translate('Zone') }}</small>
                    <select name="zone_id" class="form-control js-select2-custom">
                        <option value="all">{{ translate('All zones') }}</option>
                        @foreach(\App\CentralLogics\Helpers::zones_dropdown() as $z)
                            <option value="{{ $z['id'] }}" {{ isset($zone) && $zone->id == $z['id'] ? 'selected' : '' }}>{{ $z['name'] }}</option>
                        @endforeach
                    </select>
                @endif

                <div class="card-footer sidebar-footer">
                    <div class="row gx-2">
                        <div class="col">
                            <a class="btn btn-block btn-white" href="{{ request()->fullUrlWithoutQuery(['filter', 'job_type', 'zone_id', 'page']) }}">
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
