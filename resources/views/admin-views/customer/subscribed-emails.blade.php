@php use App\CentralLogics\Helpers; @endphp
@extends('layouts.admin.app')
@section('title', translate('Subscribed emails'))
@push('css_or_js')
    <meta name="csrf-token" content="{{ csrf_token() }}">
@endpush
@section('content')
    @php($subscriber_filters = array_filter(request()->only(['join_date', 'filter', 'show_limit']), fn ($value) => !in_array($value, [null, ''], true)))
    <div class="content container-fluid">
        <div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <h1 class="page-header-title">
                <span class="page-header-icon">
                    <img src="{{asset('public/assets/admin/img/email.png')}}" alt="">
                </span>
                <span>{{ translate('Subscriber list') }}
                <span class="badge badge-soft-dark ml-2" id="count">{{ $subscribedCustomers->total() }}</span></span>
            </h1>
            <a class="btn btn-sm btn-white min-height-40 filter-button-show" href="javascript:;"
               role="button" aria-expanded="false" aria-controls="datatableFilterSidebar">
                <i class="tio-filter-list mr-1"></i> {{ translate('messages.Filter') }}
                @if(count($subscriber_filters))
                    <span class="badge badge-success badge-pill ml-1">{{ count($subscriber_filters) }}</span>
                @endif
            </a>
        </div>

        @php($subscriber_total = max((int) $stats['total'], 1))
        @php($customer_kpis = [
            ['label' => translate('Total subscribers'), 'icon' => 'tio-email-outlined', 'tone' => 'teal', 'value' => number_format((int) $stats['total']), 'foot_label' => translate('New this month'), 'foot_value' => number_format((int) $stats['this_month']), 'foot_class' => 'mdb-delta--tone'],
            ['label' => translate('Registered customers'), 'icon' => 'tio-user-outlined', 'tone' => 'green', 'value' => number_format((int) $stats['registered']), 'foot_label' => translate('Of total'), 'foot_value' => round((int) $stats['registered'] / $subscriber_total * 100) . '%', 'foot_class' => 'mdb-delta--tone'],
            ['label' => translate('Guest subscribers'), 'icon' => 'tio-incognito', 'tone' => 'slate', 'value' => number_format((int) $stats['guest']), 'foot_label' => translate('Of total'), 'foot_value' => round((int) $stats['guest'] / $subscriber_total * 100) . '%', 'foot_class' => 'mdb-delta--tone'],
        ])
        @include('admin-views.customer.partials._customer_kpis')

        <div class="card">
            <div class="card-header border-0 py-2">
                <div class="search--button-wrapper justify-content-end">
                    <form class="search-form mr-auto">
                        @foreach($subscriber_filters as $name => $value)
                            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                        @endforeach
                        <div class="input-group input--group">
                            <input type="search" name="search" class="form-control"
                                   placeholder="{{ translate('Search by email') }}"
                                   aria-label="{{translate('messages.Search')}}" value="{{request()?->search}}">
                            <button type="submit" class="btn btn--secondary"><i class="tio-search"></i></button>
                        </div>
                    </form>
                    @if(request()->input('search'))
                        <a class="btn btn--reset" href="{{ request()->fullUrlWithoutQuery(['search', 'page']) }}"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</a>
                    @endif

                    <div class="hs-unfold">
                        <a class="js-hs-unfold-invoker btn btn-sm btn-white dropdown-toggle min-height-40"
                           href="javascript:"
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
                               href="{{route('admin.users.customer.subscriber-export', array_merge(request()->query(), ['type' => 'excel']))}}">
                                <img class="avatar avatar-xss avatar-4by3 mr-2"
                                     src="{{ asset('public/assets/admin/svg/components/excel.svg') }}"
                                     alt="Image Description">
                                Excel
                            </a>
                            <a id="export-csv" class="dropdown-item"
                               href="{{route('admin.users.customer.subscriber-export', array_merge(request()->query(), ['type' => 'csv']))}}">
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
                <div class="table-responsive datatable-custom">
                    <table id="datatable"
                        class="table table-hover table-borderless table-thead-bordered table-nowrap table-align-middle card-table generalData"
                        data-hs-datatables-options='{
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
                            <th class="border-0">{{ translate('messages.email') }}</th>
                            <th class="border-0">{{ translate('messages.Customer account') }}</th>
                            <th class="border-0">{{ translate('Phone') }}</th>
                            <th class="border-0 text-center col--numeric">{{ translate('messages.Orders') }}</th>
                            <th class="border-0">{{ translate('messages.Subscribed on') }}</th>
                            <th class="border-0 text-center">{{ translate('messages.Action') }}</th>
                        </tr>
                        </thead>
                        <tbody id="set-rows">
                        @if (count($subscribedCustomers))
                            @foreach ($subscribedCustomers as $customer)
                                @php($linked = ($linkedCustomers ?? collect())->get(strtolower($customer->email)))
                                <tr>
                                    <td>
                                        <div class="d-flex align-items-center gap-2 min-w-220">
                                            @include('partials._user-avatar', [
                                                'imageUrl'    => $linked?->image_full_url,
                                                'proStatus'   => $linked?->pro_status ?? false,
                                                'size'        => 36,
                                                'placeholder' => asset('public/assets/admin/img/placeholder.png'),
                                                'alt'         => $customer->email,
                                            ])
                                            <div class="max-w-215px">
                                                <span class="d-block text-truncate text-title" title="{{ $customer->email }}">{{ $customer->email }}</span>
                                                <small class="d-block text-muted">ID #{{ $customer->id }}</small>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        @if($linked)
                                            <a href="{{ route('admin.users.customer.view', [$linked->id]) }}"
                                               class="text--hover">
                                                {{ trim($linked->f_name . ' ' . $linked->l_name) ?: translate('messages.N/A') }}
                                            </a>
                                            <div class="mt-1">
                                                @if($linked->status)
                                                    <span class="badge badge-soft-success">{{ translate('messages.Active') }}</span>
                                                @else
                                                    <span class="badge badge-soft-danger">{{ translate('messages.Inactive') }}</span>
                                                @endif
                                            </div>
                                        @else
                                            <span class="badge badge-soft-secondary">{{ translate('messages.Guest subscriber') }}</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if($linked?->phone)
                                            <a href="tel:{{ $linked->phone }}" class="text--hover">{{ $linked->phone }}</a>
                                        @else
                                            <span class="text-muted">-</span>
                                        @endif
                                    </td>
                                    <td class="text-center col--numeric">
                                        @if($linked)
                                            <span class="{{ $linked->order_count ? 'text-title' : 'text-muted' }}">{{ $linked->order_count ?? 0 }}</span>
                                        @else
                                            <span class="text-muted">-</span>
                                        @endif
                                    </td>
                                    <td>
                                        <span class="table-when">
                                            <span class="table-when__day">{{ Helpers::date_format($customer->created_at) }}</span>
                                            <span class="table-when__ago" title="{{ Helpers::time_date_format($customer->created_at) }}">{{ \Illuminate\Support\Carbon::parse($customer->created_at)->diffForHumans() }}</span>
                                        </span>
                                    </td>
                                    <td class="text-center">
                                        <div class="d-flex justify-content-center gap-2">
                                            <a class="btn action-btn action-btn--copy"
                                               href="javascript:" onclick="copy_text(@js($customer->email))"
                                               title="{{ translate('messages.Copy email') }}">
                                                <i class="tio-copy"></i>
                                            </a>
                                            <a class="btn action-btn action-btn--send"
                                               href="mailto:{{ $customer->email }}"
                                               title="{{ translate('messages.Send email') }}">
                                                <i class="tio-send"></i>
                                            </a>
                                            @if($linked)
                                                <a class="btn action-btn action-btn--view"
                                                   href="{{ route('admin.users.customer.view', [$linked->id]) }}"
                                                   title="{{ translate('messages.View customer') }}">
                                                    <i class="tio-visible-outlined"></i>
                                                </a>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        @endif
                        </tbody>

                    </table>
                </div>
                @if(count($subscribedCustomers) !== 0)
                    <hr>
                @endif
                <div class="page-area">
                    {!! $subscribedCustomers->withQueryString()->links() !!}
                </div>
                @if(count($subscribedCustomers) === 0)
                    <div class="empty--data">
                        <img src="{{asset('/public/assets/admin/svg/illustrations/sorry.svg')}}" alt="public">
                        <h5>
                            {{translate('No data found')}}
                        </h5>
                    </div>
                @endif
            </div>
        </div>

    </div>

    <div id="datatableFilterSidebar" class="filter-drawer sidebar sidebar-bordered sidebar-box-shadow">
        <div class="card card-lg sidebar-card sidebar-footer-fixed">
            @include('partials._filter-drawer-head', [
                'fd_title' => translate('Subscriber filter'),
            ])

            <form class="card-body sidebar-body sidebar-scrollbar" method="get" id="subscriber_filter_form">
                @if(request('search'))
                    <input type="hidden" name="search" value="{{ request('search') }}">
                @endif

                <small class="text-cap mb-3">{{ translate('Subscription date') }}</small>
                <div class="position-relative">
                    <span class="tio-calendar icon-absolute-on-right"></span>
                    <input type="text" data-title="{{ translate('Select date range') }}" readonly name="join_date" value="{{ request('join_date') }}" class="date-range-picker pull-right form-control">
                </div>

                <hr class="my-4">

                <small class="text-cap mb-3">{{ translate('Sort by') }}</small>
                <select name="filter" class="form-control js-select2-custom">
                    <option value="">{{ translate('Newest first') }}</option>
                    <option value="oldest" {{ request('filter') === 'oldest' ? 'selected' : '' }}>{{ translate('Oldest first') }}</option>
                </select>

                <hr class="my-4">

                <small class="text-cap mb-3">{{ translate('Choose first') }}</small>
                <input type="number" min="1" name="show_limit" class="form-control" value="{{ request('show_limit') }}" placeholder="{{ translate('Ex') }}: 100">

                <div class="card-footer sidebar-footer">
                    <div class="row gx-2">
                        <div class="col">
                            <a class="btn btn-block btn-white" href="{{ request()->fullUrlWithoutQuery(['join_date', 'filter', 'show_limit', 'page']) }}">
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
