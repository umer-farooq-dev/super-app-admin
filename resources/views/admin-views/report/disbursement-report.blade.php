@extends('layouts.admin.app')

@section('title', translate('Disbursement report'))

@push('css_or_js')
@endpush

@section('content')
    <div class="content container-fluid">
        @php
            $isProviderContext = addon_published_status('Rental') || addon_published_status('Service');
            $storeSlashProvider = $isProviderContext ? translate('messages.Store') . '/' . translate('messages.Provider') : translate('messages.Store');
            $excludedModuleTypes = ['ride-share'];
            if (! addon_published_status('Rental')) {
                $excludedModuleTypes[] = 'rental';
            }
            if (! addon_published_status('Service')) {
                $excludedModuleTypes[] = 'service';
            }
            $disbursement_filters = array_filter(request()->only(['zone_id', 'module_id', 'store_id', 'delivery_man_id', 'rider_id', 'payment_method_id', 'status', 'filter', 'from', 'to']), fn ($value) => !in_array($value, [null, '', 'all', 'all_time'], true));
            $disbursement_filter_count = count(array_diff_key($disbursement_filters, ['to' => true]));
        @endphp
        <div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h1 class="page-header-title">
                    <span class="page-header-icon">
                        <img src="{{asset('/public/assets/admin/img/report/new/disburstment.png')}}" alt="">
                    </span>
                    <span>{{ translate('Disbursement report') }}</span>
                </h1>
            </div>
            <a class="btn btn-sm btn-white min-height-40 filter-button-show" href="javascript:;"
               role="button" aria-expanded="false" aria-controls="datatableFilterSidebar">
                <i class="tio-filter-list mr-1"></i> {{ translate('messages.Filter') }}
                @if($disbursement_filter_count)
                    <span class="badge badge-success badge-pill ml-1">{{ $disbursement_filter_count }}</span>
                @endif
            </a>
        </div>
        <div class="js-nav-scroller hs-nav-scroller-horizontal mb-20">
            <ul class="nav mb-0 nav-tabs border-0 nav--tabs nav--pills">
                <li class="nav-item">
                    <a class="nav-link {{ $tab=='store'?'active':'' }}" href="{{ route('admin.transactions.report.disbursement_report',  ['tab' => 'store']) }}" >{{ $isProviderContext ? translate('Vendor disbursements') : translate('Store disbursements') }}</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link {{ $tab=='delivery_man'?'active':'' }}" href="{{ route('admin.transactions.report.disbursement_report',  ['tab' => 'delivery_man']) }}">{{ translate('Deliveryman disbursements') }}</a>
                </li>
                @if(addon_published_status('RideShare'))
                <li class="nav-item">
                    <a class="nav-link {{ $tab=='rider'?'active':'' }}" href="{{ route('admin.transactions.report.disbursement_report',  ['tab' => 'rider']) }}">{{ translate('Rider disbursements') }}</a>
                </li>
                @endif
            </ul>
        </div>
        @php($disbursement_cards = [
            ['label' => translate('Completed disbursements'), 'hint' => translate('The amount of disbursement is completed.'), 'icon' => 'tio-checkmark-circle-outlined', 'tone' => 'teal', 'value' => $completed],
            ['label' => translate('Pending disbursements'), 'hint' => translate('All the pending disbursement requests that require admin\'s action (complete/cancel).'), 'icon' => 'tio-hourglass', 'tone' => 'amber', 'value' => $pending],
            ['label' => translate('Canceled transactions'), 'hint' => translate('See all the canceled disbursement amounts here.'), 'icon' => 'tio-clear-circle-outlined', 'tone' => 'red', 'value' => $canceled],
        ])
        <div class="mdb-kpis mdb-kpis--fluid mb-3">
            @foreach ($disbursement_cards as $card)
                <div class="mdb-kpi mdb-tone--{{ $card['tone'] }}">
                    <span class="mdb-kpi__top">
                        <span class="mdb-kpi__icon"><i class="{{ $card['icon'] }}"></i></span>
                    </span>
                    <span class="mdb-kpi__label">
                        {{ $card['label'] }}
                        <i class="tio-info-outined" tabindex="0" data-toggle="tooltip" data-placement="top" title="{{ $card['hint'] }}"></i>
                    </span>
                    <span class="mdb-kpi__value">{{ \App\CentralLogics\Helpers::format_currency($card['value']) }}</span>
                </div>
            @endforeach
        </div>

        <div class="card">
        <div class="card-header border-0 py-2">
            <div class="search--button-wrapper">
                <h2 class="card-title">
                    {{ translate('Total disbursements') }} <span class="badge badge-soft-secondary ml-2" id="countItems">{{ $disbursements->total() }}</span>
                </h2>
                <form class="search-form">
                    @foreach($disbursement_filters as $name => $value)
                        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                    @endforeach
                    <div class="input--group input-group input-group-merge input-group-flush">
                        <input class="form-control" value="{{ request()?->search  ?? null }}" placeholder="{{ translate('Search by ID') }}" name="search">
                        <button type="submit" class="btn btn--secondary"><i class="tio-search"></i></button>
                    </div>
                </form>
                @if(request()->input('search'))
                    <a class="btn btn--primary ml-2" href="{{ request()->fullUrlWithoutQuery(['search', 'page']) }}"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</a>
                @endif
                <div class="hs-unfold ml-3">
                    <a class="js-hs-unfold-invoker btn btn-sm btn-white dropdown-toggle min-height-40" href="javascript:;"
                       data-hs-unfold-options='{
                            "target": "#usersExportDropdown",
                            "type": "css-animation"
                        }'>
                        <i class="tio-download-to mr-1"></i> {{translate('messages.Export')}}
                    </a>
                    <div id="usersExportDropdown"
                         class="hs-unfold-content dropdown-unfold dropdown-menu dropdown-menu-sm-right">
                        <span class="dropdown-header">{{translate('messages.Download options')}}</span>
                        <a id="export-excel" class="dropdown-item" href="{{route('admin.transactions.report.disbursement_report_export', array_merge(request()->query(), ['type' => 'excel', 'tab' => $tab]))}}">
                            <img class="avatar avatar-xss avatar-4by3 mr-2" src="{{asset('public/assets/admin')}}/svg/components/excel.svg" alt="Image Description">
                            Excel
                        </a>
                        <a id="export-csv" class="dropdown-item" href="{{route('admin.transactions.report.disbursement_report_export', array_merge(request()->query(), ['type' => 'csv', 'tab' => $tab]))}}">
                            <img class="avatar avatar-xss avatar-4by3 mr-2" src="{{asset('public/assets/admin')}}/svg/components/placeholder-csv-format.svg" alt="Image Description">
                            CSV
                        </a>
                    </div>
                </div>
            </div>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-thead-bordered table-align-middle card-table">
                    <thead>
                    <tr>
                        <th>ID</th>
                        @if($tab=='store')
                        <th>{{ $storeSlashProvider }} {{ translate('Information') }}</th>
                        @else
                        <th>{{ translate('Deliveryman information') }}</th>
                        @endif
                        <th>{{ translate('Created at') }}</th>
                        <th>{{ translate('Disburse amount') }}</th>
                        <th>{{ translate('Payment method') }}</th>
                        <th>{{ translate('Status') }}</th>
                        <th class="text-center">
                            <div class="text-center">
                                {{ translate('Action') }}
                            </div>
                        </th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach($disbursements as $key => $disbursement)
                        <tr>
                            <td>
                                #{{ $disbursement->disbursement_id }}
                            </td>
                            @if($tab=='store')
                            <td>
                                {{-- Paid to the vendor, for all their stores (multi-store plan, decision #17). --}}
                                @if($disbursement?->vendor)
                                    <a href="{{ route('admin.users.vendor.view', $disbursement->vendor_id) }}" class="table-rest-info">
                                        <div class="info">
                                                <span class="d-block text-body">
                                                    {{ Str::limit(trim($disbursement->vendor?->f_name.' '.$disbursement->vendor?->l_name), 20, '...') }}<br>
                                                </span>
                                                <span class="d-block fs-12 text-muted">{{ Str::limit($disbursement->vendor?->stores->pluck('name')->implode(', '), 30, '...') }}</span>
                                        </div>
                                    </a>
                                @else
                                    <span class="text-muted">{{ translate('messages.N/A') }}</span>
                                @endif
                            </td>
                            @elseif($tab=='delivery_man')
                                <td>
                                    <a href="{{route('admin.users.delivery-man.preview', $disbursement->delivery_man_id)}}"
                                       class="table-rest-info">
                                        <div class="info">
                                            <span class="d-block text-body">
                                                {{$disbursement->delivery_man?->f_name.' '.$disbursement->delivery_man?->l_name}}
                                            </span>
                                        </div>
                                    </a>
                                </td>
                            @else
                                <td>
                                    @if($disbursement->delivery_man_id)
                                        <a href="{{route('admin.users.rider.preview', $disbursement->delivery_man_id)}}"
                                           class="table-rest-info">
                                            <div class="info">
                                                <span class="d-block text-body">
                                                    {{$disbursement->rider?->f_name.' '.$disbursement->rider?->l_name}}
                                                </span>
                                            </div>
                                        </a>
                                    @else
                                        <div class="info">
                                            <span class="d-block text-body">
                                                {{$disbursement->rider?->f_name.' '.$disbursement->rider?->l_name}}
                                            </span>
                                        </div>
                                    @endif
                                </td>
                            @endif
                            <td>
                                {{ \App\CentralLogics\Helpers::time_date_format($disbursement->created_at)  }}
                            </td>
                            <td>
                                {{\App\CentralLogics\Helpers::format_currency($disbursement['disbursement_amount'])}}
                            </td>
                            <td>
                                <div>
                                    {{$disbursement->withdraw_method?->method_name ?? translate('messages.N/A')}}
                                </div>
                            </td>
                            <td>
                                @if($disbursement->status=='pending')
                                    <label class="badge badge-soft-primary">{{ translate('Pending') }}</label>
                                @elseif($disbursement->status=='completed')
                                    <label class="badge badge-soft-success">{{ translate('Completed') }}</label>
                                @else
                                    <label class="badge badge-soft-danger">{{ translate('Canceled') }}</label>
                                @endif
                            </td>
                            <td>
                                <div class="btn--container justify-content-center">
                                    <a class="btn btn-sm action-btn action-btn--view" data-toggle="modal" data-target="#payment-info-{{$disbursement->id}}" title="{{ translate('View details') }}">
                                        <i class="tio-visible-outlined"></i>
                                    </a>
                                </div>
                            </td>
                            @if($tab=='store')
                            <div class="modal fade" id="payment-info-{{$disbursement->id}}">
                                <div class="modal-dialog modal-xl">
                                    <div class="modal-content">
                                        <div class="modal-header pb-4">
                                            <button type="button" class="payment-modal-close btn-close border-0 outline-0 bg-transparent" data-dismiss="modal">
                                                <i class="tio-clear"></i>
                                            </button>
                                            <div class="w-100 text-center">
                                                <h2 class="mb-2">{{ translate('Payment information') }}</h2>
                                                <div>
                                                    <span class="mr-2">{{ translate('Disbursement ID') }}</span>
                                                    <strong>#{{$disbursement->disbursement_id}}</strong>
                                                </div>
                                                <div class="mt-2">
                                                    <span class="mr-2">{{ translate('Status') }}</span>
                                                    @if($disbursement->status=='pending')
                                                        <label class="badge badge-soft-primary">{{ translate('Pending') }}</label>
                                                    @elseif($disbursement->status=='completed')
                                                        <label class="badge badge-soft-success">{{ translate('Completed') }}</label>
                                                    @else
                                                        <label class="badge badge-soft-danger">{{ translate('Canceled') }}</label>
                                                    @endif
                                                </div>
                                            </div>
                                        </div>
                                        <div class="modal-body">
                                            <div class="card shadow--card-2">
                                                <div class="card-body">
                                                    <div class="d-flex flex-wrap payment-info-modal-info p-xl-4">
                                                        <div class="item">
                                                            <h5>{{ $storeSlashProvider }} {{ translate('Information') }}</h5>
                                                            <ul class="item-list">
                                                                <li class="d-flex flex-wrap">
                                                                    <span class="name">{{ translate('Name') }}</span>
                                                                    <span>:</span>
                                                                    <strong>{{ $disbursement?->vendor?->stores?->pluck('name')->implode(', ') }}</strong>
                                                                </li>
                                                                <li class="d-flex flex-wrap">
                                                                    <span class="name">{{ translate('Contact') }}</span>
                                                                    <span>:</span>
                                                                    <strong>{{ $disbursement?->vendor?->phone }}</strong>
                                                                </li>
                                                            </ul>
                                                        </div>
                                                        <div class="item">
                                                            <h5>{{ translate('Owner information') }}</h5>
                                                            <ul class="item-list">
                                                                <li class="d-flex flex-wrap">
                                                                    <span class="name">{{ translate('Name') }}</span>
                                                                    <span>:</span>
                                                                    <strong>{{ trim(($disbursement?->vendor?->f_name ?? '') . ' ' . ($disbursement?->vendor?->l_name ?? '')) ?: translate('messages.N/A') }}</strong>
                                                                </li>
                                                                <li class="d-flex flex-wrap">
                                                                    <span class="name">{{ translate('email') }}</span>
                                                                    <span>:</span>
                                                                    <strong>{{ $disbursement?->vendor?->email ?? translate('messages.N/A') }}</strong>
                                                                </li>
                                                            </ul>
                                                        </div>
                                                        <div class="item w-100">
                                                            <h5>{{ translate('Account information') }}</h5>
                                                            <ul class="item-list">
                                                                <li class="d-flex flex-wrap">
                                                                    <span class="name">{{ translate('Payment method') }}</span><strong>{{ $disbursement?->withdraw_method?->method_name ?? translate('messages.N/A') }}</strong>
                                                                </li>
                                                                <li class="d-flex flex-wrap">
                                                                    <span class="name">{{ translate('Amount') }}</span>
                                                                    <strong>{{\App\CentralLogics\Helpers::format_currency($disbursement['disbursement_amount'])}}</strong>
                                                                </li>
                                                                @forelse(json_decode($disbursement?->withdraw_method?->method_fields, true) ?? [] as $key=> $item)
                                                                    <li class="d-flex flex-wrap">
                                                                        <span class="name">{{  translate($key) }}</span>
                                                                        <strong>{{$item}}</strong>
                                                                    </li>
                                                                @empty

                                                                @endforelse

                                                            </ul>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            @elseif($tab=='delivery_man')
                                <div class="modal fade" id="payment-info-{{$disbursement->id}}">
                                    <div class="modal-dialog modal-xl">
                                        <div class="modal-content">
                                            <div class="modal-header pb-4">
                                                <button type="button" class="payment-modal-close btn-close border-0 outline-0 bg-transparent" data-dismiss="modal">
                                                    <i class="tio-clear"></i>
                                                </button>
                                                <div class="w-100 text-center">
                                                    <h2 class="mb-2">{{ translate('Payment information') }}</h2>
                                                    <div>
                                                        <span class="mr-2">{{ translate('Disbursement ID') }}</span>
                                                        <strong>#{{$disbursement->disbursement_id}}</strong>
                                                    </div>
                                                    <div class="mt-2">
                                                        <span class="mr-2">{{ translate('Status') }}</span>
                                                        @if($disbursement->status=='pending')
                                                            <label class="badge badge-soft-primary">{{ translate('Pending') }}</label>
                                                        @elseif($disbursement->status=='completed')
                                                            <label class="badge badge-soft-success">{{ translate('Completed') }}</label>
                                                        @else
                                                            <label class="badge badge-soft-danger">{{ translate('Canceled') }}</label>
                                                        @endif
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="modal-body">
                                                <div class="card shadow--card-2">
                                                    <div class="card-body">
                                                        <div class="d-flex flex-wrap payment-info-modal-info p-xl-4">
                                                            <div class="item">
                                                                <h5>{{ translate('Deliveryman information') }}</h5>
                                                                <ul class="item-list">
                                                                    <li class="d-flex flex-wrap">
                                                                        <span class="name">{{ translate('Name') }}</span>
                                                                        <span>:</span>
                                                                        <strong>{{$disbursement->delivery_man?->f_name.' '.$disbursement->delivery_man?->l_name}}</strong>
                                                                    </li>
                                                                    <li class="d-flex flex-wrap">
                                                                        <span class="name">{{ translate('Contact') }}</span>
                                                                        <span>:</span>
                                                                        <strong>{{$disbursement?->delivery_man?->phone}}</strong>
                                                                    </li>
                                                                </ul>
                                                            </div>
                                                            <div class="item">

                                                            </div>
                                                            <div class="item w-100">
                                                                <h5>{{ translate('Account information') }}</h5>
                                                                <ul class="item-list">
                                                                    <li class="d-flex flex-wrap">
                                                                        <span class="name">{{ translate('Payment method') }}</span><strong>{{$disbursement->withdraw_method?->method_name ?? translate('messages.N/A')}}</strong>
                                                                    </li>
                                                                    <li class="d-flex flex-wrap">
                                                                        <span class="name">{{ translate('Amount') }}</span>
                                                                        <strong>{{\App\CentralLogics\Helpers::format_currency($disbursement['disbursement_amount'])}}</strong>
                                                                    </li>
                                                                    @forelse(json_decode($disbursement->withdraw_method?->method_fields, true) ?? [] as $key=> $item)
                                                                        <li class="d-flex flex-wrap">
                                                                            <span class="name">{{  translate($key) }}</span>
                                                                            <strong>{{$item}}</strong>
                                                                        </li>
                                                                    @empty

                                                                    @endforelse

                                                                </ul>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            @else
                                <div class="modal fade" id="payment-info-{{$disbursement->id}}">
                                    <div class="modal-dialog modal-xl">
                                        <div class="modal-content">
                                            <div class="modal-header pb-4">
                                                <button type="button" class="payment-modal-close btn-close border-0 outline-0 bg-transparent" data-dismiss="modal">
                                                    <i class="tio-clear"></i>
                                                </button>
                                                <div class="w-100 text-center">
                                                    <h2 class="mb-2">{{ translate('Payment information') }}</h2>
                                                    <div>
                                                        <span class="mr-2">{{ translate('Disbursement ID') }}</span>
                                                        <strong>#{{$disbursement->disbursement_id}}</strong>
                                                    </div>
                                                    <div class="mt-2">
                                                        <span class="mr-2">{{ translate('Status') }}</span>
                                                        @if($disbursement->status=='pending')
                                                            <label class="badge badge-soft-primary">{{ translate('Pending') }}</label>
                                                        @elseif($disbursement->status=='completed')
                                                            <label class="badge badge-soft-success">{{ translate('Completed') }}</label>
                                                        @else
                                                            <label class="badge badge-soft-danger">{{ translate('Canceled') }}</label>
                                                        @endif
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="modal-body">
                                                <div class="card shadow--card-2">
                                                    <div class="card-body">
                                                        <div class="d-flex flex-wrap payment-info-modal-info p-xl-4">
                                                            <div class="item">
                                                                <h5>{{ translate('Rider information') }}</h5>
                                                                <ul class="item-list">
                                                                    <li class="d-flex flex-wrap">
                                                                        <span class="name">{{ translate('Name') }}</span>
                                                                        <span>:</span>
                                                                        <strong>{{$disbursement->rider?->f_name.' '.$disbursement->rider?->l_name}}</strong>
                                                                    </li>
                                                                    <li class="d-flex flex-wrap">
                                                                        <span class="name">{{ translate('Contact') }}</span>
                                                                        <span>:</span>
                                                                        <strong>{{$disbursement?->rider?->phone}}</strong>
                                                                    </li>
                                                                </ul>
                                                            </div>
                                                            <div class="item">

                                                            </div>
                                                            <div class="item w-100">
                                                                <h5>{{ translate('Account information') }}</h5>
                                                                <ul class="item-list">
                                                                    <li class="d-flex flex-wrap">
                                                                        <span class="name">{{ translate('Payment method') }}</span><strong>{{$disbursement->withdraw_method?->method_name ?? translate('messages.N/A')}}</strong>
                                                                    </li>
                                                                    <li class="d-flex flex-wrap">
                                                                        <span class="name">{{ translate('Amount') }}</span>
                                                                        <strong>{{\App\CentralLogics\Helpers::format_currency($disbursement['disbursement_amount'])}}</strong>
                                                                    </li>
                                                                    @forelse(json_decode($disbursement->withdraw_method?->method_fields, true) ?? [] as $key=> $item)
                                                                        <li class="d-flex flex-wrap">
                                                                            <span class="name">{{  translate($key) }}</span>
                                                                            <strong>{{$item}}</strong>
                                                                        </li>
                                                                    @empty

                                                                    @endforelse

                                                                </ul>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            @endif
                        </tr>
                    @endforeach
                    </tbody>
                </table>

                @if(count($disbursements) === 0)
                    <div class="empty--data">
                        <img src="{{asset('/public/assets/admin/svg/illustrations/sorry.svg')}}" alt="public">
                        <h5>
                            {{translate('No data found')}}
                        </h5>
                    </div>
                @endif
            </div>
        </div>
        <div class="page-area px-4 pb-3">
            <div class="d-flex align-items-center justify-content-end">
                <div>
                    {!!$disbursements->links()!!}
                </div>
            </div>
        </div>
        </div>

    </div>

    <div id="datatableFilterSidebar" class="filter-drawer sidebar sidebar-bordered sidebar-box-shadow">
        <div class="card card-lg sidebar-card sidebar-footer-fixed">
            @include('partials._filter-drawer-head', [
                'fd_title' => translate('Disbursement filter'),
            ])

            <form class="card-body sidebar-body sidebar-scrollbar" method="get" id="disbursement_filter_form">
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

                @if($tab=='store')
                    <small class="text-cap mb-3">{{ translate('Module') }}</small>
                    <select name="module_id" id="disbursement_module" class="form-control js-select2-custom">
                        <option value="" {{ !request('module_id') ? 'selected' : '' }}>{{ translate('All modules') }}</option>
                        @foreach (\App\CentralLogics\Helpers::modules_list()->where('module_type', '!=', 'parcel')->whereNotIn('module_type', $excludedModuleTypes) as $module)
                            <option value="{{ $module->id }}" {{ request('module_id') == $module->id ? 'selected' : '' }}>{{ $module['module_name'] }}</option>
                        @endforeach
                    </select>

                    <hr class="my-4">

                    <small class="text-cap mb-3">{{ $storeSlashProvider }}</small>
                    <select name="store_id" id="disbursement_store"
                            data-placeholder="{{ $isProviderContext ? translate('Select store') . '/' . translate('Provider') : translate('Select store') }}"
                            class="form-control">
                        @if (isset($store))
                            <option value="{{ $store->id }}" data-verified="{{ (int) $store->verified_seller }}" selected>{{ $store->name }}</option>
                        @else
                            <option value="all" selected>{{ $isProviderContext ? translate('All stores') . '/' . translate('Provider') : translate('All stores') }}</option>
                        @endif
                    </select>
                @elseif($tab=='delivery_man')
                    <small class="text-cap mb-3">{{ translate('Deliveryman') }}</small>
                    <select name="delivery_man_id" id="deliveryman" data-placeholder="{{ translate('Select deliveryman') }}" class="form-control">
                        @if (isset($delivery_man))
                            <option value="{{ $delivery_man->id }}" selected>{{ $delivery_man->f_name . ' ' . $delivery_man->l_name }}</option>
                        @else
                            <option value="all" selected>{{ translate('All deliverymen') }}</option>
                        @endif
                    </select>
                @else
                    <small class="text-cap mb-3">{{ translate('Rider') }}</small>
                    <select name="rider_id" id="rider" data-placeholder="{{ translate('Select rider') }}" class="form-control">
                        @if (isset($rider))
                            <option value="{{ $rider->id }}" selected>{{ $rider->f_name . ' ' . $rider->l_name }}</option>
                        @else
                            <option value="all" selected>{{ translate('All riders') }}</option>
                        @endif
                    </select>
                @endif

                <hr class="my-4">

                <small class="text-cap mb-3">{{ translate('Payment method') }}</small>
                <select name="payment_method_id" class="form-control js-select2-custom">
                    <option value="all">{{ translate('All payment method') }}</option>
                    @foreach($withdrawal_methods as $item)
                        <option value="{{ $item['id'] }}" {{ isset($payment_method_id) && $payment_method_id == $item['id'] ? 'selected' : '' }}>{{ $item['method_name'] }}</option>
                    @endforeach
                </select>

                <hr class="my-4">

                <small class="text-cap mb-3">{{ translate('Status') }}</small>
                <select name="status" class="form-control js-select2-custom">
                    <option value="all" {{ $status == 'all' ? 'selected' : '' }}>{{ translate('All status') }}</option>
                    <option value="pending" {{ $status == 'pending' ? 'selected' : '' }}>{{ translate('Pending') }}</option>
                    <option value="completed" {{ $status == 'completed' ? 'selected' : '' }}>{{ translate('Completed') }}</option>
                    <option value="canceled" {{ $status == 'canceled' ? 'selected' : '' }}>{{ translate('Canceled') }}</option>
                </select>

                <hr class="my-4">

                <small class="text-cap mb-3">{{ translate('Duration') }}</small>
                <select name="filter" id="disbursement_duration" class="form-control js-select2-custom">
                    <option value="all_time" {{ $filter == 'all_time' ? 'selected' : '' }}>{{ translate('All time') }}</option>
                    <option value="this_year" {{ $filter == 'this_year' ? 'selected' : '' }}>{{ translate('This year') }}</option>
                    <option value="previous_year" {{ $filter == 'previous_year' ? 'selected' : '' }}>{{ translate('Previous year') }}</option>
                    <option value="this_month" {{ $filter == 'this_month' ? 'selected' : '' }}>{{ translate('This month') }}</option>
                    <option value="this_week" {{ $filter == 'this_week' ? 'selected' : '' }}>{{ translate('This week') }}</option>
                    <option value="custom" {{ $filter == 'custom' ? 'selected' : '' }}>{{ translate('Custom') }}</option>
                </select>

                <div class="fd-daterange mt-3 {{ $filter == 'custom' ? '' : 'd-none' }}" id="disbursement_custom_range">
                    <div class="fd-daterange__field">
                        <label class="fd-sublabel" for="from_date">{{ translate('From') }}</label>
                        <input type="date" name="from" id="from_date" class="form-control" value="{{ $from ?? '' }}" {{ $filter == 'custom' ? 'required' : 'disabled' }}>
                    </div>
                    <div class="fd-daterange__field">
                        <label class="fd-sublabel" for="to_date">{{ translate('To') }}</label>
                        <input type="date" name="to" id="to_date" class="form-control" value="{{ $to ?? '' }}" {{ $filter == 'custom' ? 'required' : 'disabled' }}>
                    </div>
                </div>

                <div class="card-footer sidebar-footer">
                    <div class="row gx-2">
                        <div class="col">
                            <a class="btn btn-block btn-white" href="{{ request()->fullUrlWithoutQuery(['zone_id', 'module_id', 'store_id', 'delivery_man_id', 'rider_id', 'payment_method_id', 'status', 'filter', 'from', 'to', 'page']) }}">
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
    <script src="{{ asset('public/assets/admin') }}/js/view-pages/admin-reports.js"></script>
    <script>
        "use strict";
        $(function() {
            const personPicker = function ($select, url) {
                $select.select2({
                    ajax: {
                        url: url,
                        data: function (params) {
                            return {
                                q: params.term,
                                page: params.page
                            };
                        },
                        processResults: function (data) {
                            return {
                                results: data
                            };
                        }
                    }
                });
            };

            $('#disbursement_store').select2({
                ajax: {
                    url: '{{ route('admin.store.get-stores') }}',
                    data: function(params) {
                        let zoneId = $('#zone').val();
                        let moduleId = $('#disbursement_module').val();
                        let query = {
                            q: params.term,
                            all: true,
                            include_addon_providers: 1,
                            page: params.page
                        };
                        if ($.isNumeric(zoneId)) {
                            query.zone_ids = [zoneId];
                        }
                        if (moduleId) {
                            query.module_id = moduleId;
                        }
                        return query;
                    },
                    processResults: function(data) {
                        return {
                            results: data
                        };
                    }
                }
            });

            personPicker($('#deliveryman'), '{{ url('/') }}/admin/users/delivery-man/get-deliverymen');
            personPicker($('#rider'), '{{ url('/') }}/admin/users/rider/get-deliverymen');

            $('#zone, #disbursement_module').on('change', function() {
                $('#disbursement_store').val('all').trigger('change');
            });

            $('#disbursement_duration').on('change', function() {
                let custom = $(this).val() === 'custom';
                $('#disbursement_custom_range').toggleClass('d-none', !custom).find('input').prop('disabled', !custom).prop('required', custom);
            });
        });
    </script>
@endpush
