@extends('layouts.admin.app')

@section('title', translate('Customer list'))

@push('css_or_js')
    <meta name="csrf-token" content="{{ csrf_token() }}">
@endpush

@section('content')
    @php($customer_filters = array_filter(request()->only(['storefront_id', 'order_date', 'join_date', 'filter', 'order_wise', 'show_limit']), fn ($value) => !in_array($value, [null, '', 'all'], true)))
    <div class="content container-fluid">
        <div class="page-header">
            <h1 class="page-header-title">
                <span class="page-header-icon">
                    <img src="{{asset('/public/assets/admin/img/people.png')}}" alt="">
                </span>
                <span>
                     {{ translate('messages.customers') }}
                <span class="badge badge-soft-dark ml-2" id="count">{{ $customers->total() }}</span></span>
            </h1>
        </div>

        @if($builder_published)
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 __gap-12px">
            <div class="js-nav-scroller hs-nav-scroller-horizontal mt-2">
                <ul class="nav nav-tabs border-0 nav--tabs nav--pills">
                    <li class="nav-item">
                        <a class="nav-link {{ $tab === 'main' ? 'active' : '' }}"
                           href="{{ route('admin.users.customer.list', ['tab' => 'main']) }}">
                            {{ translate('messages.Main system customers') }}
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link {{ $tab === 'storefront' ? 'active' : '' }}"
                           href="{{ route('admin.users.customer.list', ['tab' => 'storefront']) }}">
                            {{ translate('messages.Vendor storefront customers') }}
                        </a>
                    </li>
                </ul>
            </div>
        </div>
        @endif
        <div class="card">
            <div class="card-header border-0  py-2">
                <div class="search--button-wrapper justify-content-end">
                    <form class="search-form mr-auto">
                        <input type="hidden" name="tab" value="{{ $tab }}">
                        @foreach($customer_filters as $name => $value)
                            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                        @endforeach
                        <div class="input-group input--group">
                            <input id="datatableSearch_" type="search" name="search" class="form-control min-height-40"
                                value="{{ request()->input('search') }}" placeholder="{{ translate('Ex') . ': ' . translate('name email or phone') }}"
                                aria-label="Search" >
                            <button type="submit" class="btn btn--secondary min-height-40"><i class="tio-search"></i></button>
                        </div>
                    </form>
                    @if(request()->input('search'))
                    <a class="btn btn--primary ml-2" href="{{ request()->fullUrlWithoutQuery(['search', 'page']) }}"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</a>
                    @endif

                    <div class="hs-unfold mr-2">
                        <a class="btn btn-sm btn-white min-height-40 filter-button-show" href="javascript:;"
                           role="button" aria-expanded="false" aria-controls="datatableFilterSidebar">
                            <i class="tio-filter-list mr-1"></i> {{ translate('messages.Filter') }}
                            @if(count($customer_filters))
                                <span class="badge badge-success badge-pill ml-1">{{ count($customer_filters) }}</span>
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
                            <a id="export-excel" class="dropdown-item" href="{{route('admin.users.customer.export', array_merge(request()->query(), ['type' => 'excel']))}}">
                                <img class="avatar avatar-xss avatar-4by3 mr-2"
                                    src="{{ asset('public/assets/admin') }}/svg/components/excel.svg"
                                    alt="Image Description">
                                Excel
                            </a>
                            <a id="export-csv" class="dropdown-item" href="{{route('admin.users.customer.export', array_merge(request()->query(), ['type' => 'csv']))}}">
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
                    <table id="datatable"
                        class="table table-hover table-borderless table-thead-bordered table-nowrap table-align-middle card-table table--wrap-head table--sticky-actions" data-hs-datatables-options='{
                            "columnDefs": [{
                                "targets": [-1],
                                "orderable": false
                            }],
                            "order": [],
                            "info": {
                            "totalQty": "#datatableWithPaginationInfoTotalQty"
                            },
                            "search": "#datatableSearch",
                            "entries": "#datatableEntries",
                            "pageLength": 25,
                            "isResponsive": false,
                            "isShowPaging": false,
                            "paging":false
                        }'>
                        <thead class="thead-light">
                            <tr>
                                <th class="border-0">{{ translate('Customer info') }}</th>
                                <th class="border-0">{{ translate('Contact information') }}</th>
                                @if($tab === 'storefront')
                                    <th class="border-0">{{ translate('messages.storefront') }}</th>
                                @endif
                                <th class="border-0 col--numeric">{{ translate('messages.Orders') }}</th>
                                <th class="border-0">{{ translate('Last order') }}</th>
                                <th class="border-0 col--numeric">{{ translate('Wallet balance') }}</th>
                                <th class="border-0">{{ translate('Joining date') }}</th>
                                <th class="border-0">{{ translate('messages.Status') }}</th>
                                <th class="border-0 text-center">{{ translate('messages.actions') }}</th>
                            </tr>
                        </thead>
                        <tbody id="set-rows">
                            @foreach ($customers as $customer)

                                <tr>
                                    <td>
                                        <div class="d-flex align-items-center gap-2 min-w-280">
                                            @include('partials._user-avatar', [
                                                'imageUrl'  => $customer->image_full_url,
                                                'proStatus' => $customer->pro_status,
                                                'size'      => 40,
                                            ])
                                            <div>
                                                <a href="{{ route('admin.users.customer.view', [$customer['id']]) }}"
                                                    class="text-dark fw-500 text-hover-primary max-w-215px min-w-135px text-wrap line--limit-1">
                                                    {{ $customer['f_name'] ? $customer['f_name'] . ' ' . $customer['l_name'] : translate('Incomplete profile') }}
                                                </a>
                                                <span class="d-block text-muted font-size-sm">#{{ $customer['id'] }}</span>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        @if($customer['email'])
                                            <a class="d-block" href="mailto:{{ $customer['email'] }}">{{ $customer['email'] }}</a>
                                        @endif
                                        @if($customer['phone'])
                                            <a class="d-block" href="tel:{{ $customer['phone'] }}">{{ $customer['phone'] }}</a>
                                        @endif
                                        @if(!$customer['email'] && !$customer['phone'])
                                            <span class="text-muted font-size-sm">{{ translate('N/A') }}</span>
                                        @endif
                                    </td>
                                    @if($tab === 'storefront')
                                    <td>
                                        @if(isset($publishedStoreLookup[$customer->sub_tenant_id]))
                                            {{ $publishedStoreLookup[$customer->sub_tenant_id] }}
                                        @else
                                            <span class="text-muted font-size-sm">{{ translate('N/A') }}</span>
                                        @endif
                                    </td>
                                    @endif
                                    <td class="col--numeric" data-order="{{ $customer->orders_count }}">
                                        <span class="d-block text-title fw-500">{{ $customer->orders_count }}</span>
                                        <span class="d-block fs-12 text-muted">{{ \App\CentralLogics\Helpers::format_currency($customer->total_order_amount ?? 0) }}</span>
                                    </td>
                                    <td data-order="{{ $customer->last_order_at }}">
                                        @if($customer->last_order_at)
                                            <span class="table-when">
                                                <span class="table-when__day">{{ \App\CentralLogics\Helpers::date_format($customer->last_order_at) }}</span>
                                                <span class="table-when__ago" title="{{ \App\CentralLogics\Helpers::time_date_format($customer->last_order_at) }}">{{ \Carbon\Carbon::parse($customer->last_order_at)->diffForHumans() }}</span>
                                            </span>
                                        @else
                                            <span class="text-muted font-size-sm">{{ translate('No orders yet') }}</span>
                                        @endif
                                    </td>
                                    <td class="col--numeric" data-order="{{ $customer->wallet_balance ?? 0 }}">
                                        <span class="d-block text-title fw-500">{{ \App\CentralLogics\Helpers::format_currency($customer->wallet_balance ?? 0) }}</span>
                                        <span class="d-block fs-12 text-muted">
                                            {{ translate('Loyalty point') }}: {{ (float) ($customer->loyalty_point ?? 0) }}
                                        </span>
                                    </td>
                                    <td data-order="{{ $customer->created_at }}">
                                        {{ \App\CentralLogics\Helpers::date_format($customer->created_at) }}
                                    </td>
                                    <td>
                                        @include('admin-views.customer.partials._status-toggle', ['customer' => $customer])
                                    </td>
                                    <td>
                                        <div class="btn--container justify-content-center">
                                            <a class="btn action-btn action-btn--view"
                                                href="{{ route('admin.users.customer.view', [$customer['id']]) }}"
                                                title="{{ translate('messages.View customer') }}"><i
                                                    class="tio-visible-outlined"></i>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            @if(count($customers) !== 0)
            <hr>
            @endif
            <div class="page-area">
                {!! $customers->withQueryString()->links() !!}
            </div>
            @if(count($customers) === 0)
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
                'fd_title' => translate('Customer filter'),
            ])

            <form class="card-body sidebar-body sidebar-scrollbar" method="get" id="customer_filter_form">
                <input type="hidden" name="tab" value="{{ $tab }}">
                @if(request('search'))
                    <input type="hidden" name="search" value="{{ request('search') }}">
                @endif

                @if($tab === 'storefront')
                    <small class="text-cap mb-3">{{ translate('Storefront') }}</small>
                    <select name="storefront_id" class="form-control js-select2-custom">
                        <option value="">{{ translate('All storefronts') }}</option>
                        @foreach($storefronts as $sf)
                            <option value="{{ $sf->id }}" {{ (int) $storefront_id === (int) $sf->id ? 'selected' : '' }}>{{ $sf->name }}</option>
                        @endforeach
                    </select>

                    <hr class="my-4">
                @endif

                <small class="text-cap mb-3">{{ translate('Customer status') }}</small>
                <select name="filter" class="form-control js-select2-custom">
                    <option value="all">{{ translate('All customers') }}</option>
                    <option value="active" {{ request('filter') === 'active' ? 'selected' : '' }}>{{ translate('Active') }}</option>
                    <option value="blocked" {{ request('filter') === 'blocked' ? 'selected' : '' }}>{{ translate('Inactive') }}</option>
                </select>

                <hr class="my-4">

                <small class="text-cap mb-3">{{ translate('Order date') }}</small>
                <div class="position-relative">
                    <span class="tio-calendar icon-absolute-on-right"></span>
                    <input type="text" data-title="{{ translate('Select date range') }}" readonly name="order_date" value="{{ request('order_date') }}" class="date-range-picker pull-right form-control">
                </div>

                <hr class="my-4">

                <small class="text-cap mb-3">{{ translate('Joining date') }}</small>
                <div class="position-relative">
                    <span class="tio-calendar icon-absolute-on-right"></span>
                    <input type="text" data-title="{{ translate('Select date range') }}" readonly name="join_date" value="{{ request('join_date') }}" class="date-range-picker pull-right form-control">
                </div>

                <hr class="my-4">

                <small class="text-cap mb-3">{{ translate('Sort by') }}</small>
                <select name="order_wise" class="form-control js-select2-custom">
                    <option value="">{{ translate('Default') }}</option>
                    <option value="top" {{ request('order_wise') === 'top' ? 'selected' : '' }}>{{ translate('Most orders') }}</option>
                    <option value="order_amount" {{ request('order_wise') === 'order_amount' ? 'selected' : '' }}>{{ translate('Highest order amount') }}</option>
                    <option value="oldest" {{ request('order_wise') === 'oldest' ? 'selected' : '' }}>{{ translate('Oldest first') }}</option>
                    <option value="latest" {{ request('order_wise') === 'latest' ? 'selected' : '' }}>{{ translate('Newest first') }}</option>
                </select>

                <hr class="my-4">

                <small class="text-cap mb-3">{{ translate('Choose first') }}</small>
                <input type="number" min="1" name="show_limit" class="form-control" value="{{ request('show_limit') }}" placeholder="{{ translate('Ex') }}: 100">

                <div class="card-footer sidebar-footer">
                    <div class="row gx-2">
                        <div class="col">
                            <a class="btn btn-block btn-white" href="{{ request()->fullUrlWithoutQuery(['storefront_id', 'order_date', 'join_date', 'filter', 'order_wise', 'show_limit', 'page']) }}">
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
    <script src="{{asset('public/assets/admin')}}/js/view-pages/customer-list.js"></script>
@endpush
