@extends('layouts.admin.app')

@section('title', translate('Vendor details'))

@push('css_or_js')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/admin-shared.css') }}?v={{ @filemtime(public_path('assets/admin/css/admin-shared.css')) }}">
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/view-pages/delivery-man-preview.css') }}?v={{ @filemtime(public_path('assets/admin/css/view-pages/delivery-man-preview.css')) }}">
    {{-- The store table's geometry, shared with the vendor panel's store and requested lists. --}}
    @if(in_array($tab, ['stores', 'requests'], true))
        @include('vendor-views.business.stores._table_design', $tab === 'stores'
            ? ['scope' => 'admin-vendor-stores', 'minWidth' => 1360, 'columns' => [60, 220, 250, 170, 110, 90, 130, 90, 90, 150]]
            : ['scope' => 'admin-vendor-stores', 'minWidth' => 1060, 'columns' => [60, 210, 230, 180, 100, 130, 150]])
    @endif
@endpush

@section('content')
    @php($wallet = $overview['wallet'])
    @php($full_name = trim($vendor->f_name . ' ' . $vendor->l_name))
    @php($vendor_state = $vendor->isPendingApproval() ? 'pending' : ($vendor->isDenied() ? 'denied' : ($vendor->status ? 'active' : 'inactive')))
    @php($state_chips = [
        'active' => ['dmp-chip--ok', 'online', translate('messages.Active')],
        'inactive' => ['dmp-chip--danger', 'suspended', translate('Inactive')],
        'pending' => ['dmp-chip--info', null, translate('messages.Pending')],
        'denied' => ['dmp-chip--danger', null, translate('Denied')],
    ])
    @php($wallet_kpis = [
        ['label' => translate('Withdrawable balance'), 'icon' => 'tio-wallet-outlined', 'tone' => 'teal', 'value' => $wallet['balance']],
        ['label' => translate('Pending withdraw'), 'icon' => 'tio-time', 'tone' => 'amber', 'value' => $wallet['pending_withdraw']],
        ['label' => translate('Total withdrawal amount'), 'icon' => 'tio-checkmark-circle-outlined', 'tone' => 'green', 'value' => $wallet['total_withdrawn']],
        ['label' => translate('Total earning'), 'icon' => 'tio-trending-up', 'tone' => 'blue', 'value' => $wallet['total_earning']],
        ['label' => translate('Admin commission'), 'icon' => 'tio-chart-pie-1', 'tone' => 'violet', 'value' => $wallet['admin_commission']],
        ['label' => translate('This month'), 'icon' => 'tio-calendar-month', 'tone' => 'teal', 'value' => $wallet['this_month_earning']],
    ])
    <div class="content container-fluid">
        <div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <h1 class="page-header-title">
                    <i class="tio-shop-outlined"></i>
                    <span>{{ translate('Vendor details') }}</span>
                </h1>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-3">
                <a class="btn btn--danger bg--soft-danger-10 text-danger border-0 form-alert" href="javascript:"
                   data-id="delete-vendor" data-message="{{ translate('Deleting a vendor removes all their stores too.') }}">
                    <i class="tio-delete-outlined"></i> {{ translate('messages.Delete') }}
                </a>
                <form action="{{ route('admin.users.vendor.delete', $vendor->id) }}" method="post" id="delete-vendor">@csrf @method('delete')</form>

                @if($vendor->isApproved())
                    <div class="status-toggle border rounded px-3 py-2 bg-white" data-status="{{ $vendor->status ? 1 : 0 }}">
                        <span class="mr-2 font-semibold">{{ translate('messages.Status') }}</span>
                        <label class="toggle-switch toggle-switch-sm mb-0" for="vendorStatus">
                            <input type="checkbox" class="toggle-switch-input status_change_alert" id="vendorStatus"
                                   data-ajax="true"
                                   data-url="{{ route('admin.users.vendor.status', [$vendor->id, $vendor->status ? 0 : 1]) }}"
                                   data-message="{{ $vendor->status
                                        ? translate('Turning this vendor off signs them out and hides all their stores.')
                                        : translate('Want to turn this vendor on?') }}"
                                   {{ $vendor->status ? 'checked' : '' }}>
                            <span class="toggle-switch-label"><span class="toggle-switch-indicator"></span></span>
                        </label>
                    </div>
                @else
                    <a class="btn btn--reset" href="javascript:" data-drawer-url="{{ route('admin.users.vendor.request-drawer', $vendor->id) }}">
                        {{ translate('Review request') }}
                    </a>
                @endif

                <a href="{{ route('admin.users.vendor.edit', $vendor->id) }}" class="btn btn--primary">
                    <i class="tio-edit"></i> {{ translate('Edit details') }}
                </a>
            </div>
        </div>

        <div class="card dmp dmp-card mb-3">
            <div class="dmp-profile dmp-profile--solo">
                <div class="dmp-profile__main">
                    <div class="dmp-avatar">
                        <img class="onerror-image" src="{{ $vendor->image_full_url ?? asset('public/assets/admin/img/160x160/img1.jpg') }}"
                             data-onerror-image="{{ asset('public/assets/admin/img/160x160/img1.jpg') }}" alt="{{ $full_name }}">
                        @if ($state_chips[$vendor_state][1])
                            <span class="dmp-avatar__dot dmp-avatar__dot--{{ $state_chips[$vendor_state][1] }}" aria-hidden="true"></span>
                        @endif
                    </div>

                    <div class="dmp-profile__body">
                        <h3 class="dmp-name" title="{{ $full_name }}">{{ $full_name }}</h3>
                        <div class="dmp-chips">
                            <span class="dmp-chip {{ $state_chips[$vendor_state][0] }}">{{ $state_chips[$vendor_state][2] }}</span>
                            <span class="dmp-chip">#{{ $vendor->id }}</span>
                        </div>

                        <div class="dmp-contact">
                            @if ($vendor->email)
                                <a href="mailto:{{ $vendor->email }}"><i class="tio-email-outlined"></i>{{ $vendor->email }}</a>
                            @endif
                            @if ($vendor->phone)
                                <a href="tel:{{ $vendor->phone }}"><i class="tio-call-talking-quiet"></i>{{ $vendor->phone }}</a>
                            @endif
                        </div>

                        <div class="dmp-meta">
                            <div class="dmp-meta__item">
                                <span class="dmp-meta__label"><i class="tio-poi-outlined"></i> {{ translate('messages.Zone') }}</span>
                                <span class="dmp-meta__value">{{ $vendor->zone?->name ?? translate('messages.N/A') }}</span>
                            </div>
                            <div class="dmp-meta__item">
                                <span class="dmp-meta__label"><i class="tio-map-outlined"></i> {{ translate('messages.Address') }}</span>
                                <span class="dmp-meta__value" title="{{ $vendor->address }}">{{ $vendor->address ?: translate('messages.N/A') }}</span>
                            </div>
                            <div class="dmp-meta__item">
                                <span class="dmp-meta__label"><i class="tio-calendar"></i> {{ translate('Joined') }}</span>
                                <span class="dmp-meta__value">{{ \App\CentralLogics\Helpers::date_format($vendor->created_at) }}</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <ul class="nav nav-tabs border-0 nav--tabs mb-3">
            <li class="nav-item">
                <a class="nav-link {{ ! in_array($tab, ['settings', 'transactions'], true) ? 'active' : '' }}" href="{{ route('admin.users.vendor.view', $vendor->id) }}">{{ translate('Overview') }}</a>
            </li>
            <li class="nav-item">
                <a class="nav-link {{ $tab === 'transactions' ? 'active' : '' }}" href="{{ route('admin.users.vendor.view', [$vendor->id, 'tab' => 'transactions']) }}">{{ translate('Transactions') }}</a>
            </li>
            <li class="nav-item">
                <a class="nav-link {{ $tab === 'settings' ? 'active' : '' }}" href="{{ route('admin.users.vendor.view', [$vendor->id, 'tab' => 'settings']) }}">{{ translate('messages.Settings') }}</a>
            </li>
        </ul>

        @if($tab === 'transactions')
            <div class="card">
                <div class="card-header border-0 py-2">
                    <ul class="nav nav-tabs border-0 nav--tabs">
                        @foreach(['cash' => translate('messages.Payment history'),'digital' => translate('Order transactions'), 'withdraw' => translate('Withdraw transactions')] as $key => $label)
                            <li class="nav-item">
                                <a class="nav-link {{ $sub_tab === $key ? 'active' : '' }}"
                                   href="{{ route('admin.users.vendor.view', [$vendor->id, 'tab' => 'transactions', 'sub_tab' => $key]) }}">{{ $label }} ({{ $transactionCounts[$key] }})</a>
                            </li>
                        @endforeach
                    </ul>
                </div>
                <div class="card-body p-0">
                    @if($sub_tab === 'cash')
                        @include('admin-views.vendor.view.partials.cash_transaction')
                    @elseif($sub_tab === 'digital')
                        @include('admin-views.vendor.view.partials.digital_transaction')
                    @else
                        @include('admin-views.vendor.view.partials.withdraw_transaction')
                    @endif
                </div>
            </div>
        @elseif($tab === 'settings')
            @include('admin-views.vendor-management.partials._settings')
        @else
        {{-- Stores, Items, Services and Vehicles (only for a Rental / Service provider), Orders: the
             vendor panel's Business overview cards (BusinessOverviewService::presentCards). --}}
        <div class="mdb-kpis mdb-kpis--fit mb-3">
            @foreach ($overview['kpis'] as $kpi)
                <div class="mdb-kpi mdb-tone--{{ $kpi['tone'] }}">
                    <span class="mdb-kpi__top">
                        <span class="mdb-kpi__icon"><i class="{{ $kpi['icon'] }}"></i></span>
                    </span>
                    <span class="mdb-kpi__label">{{ $kpi['label'] }}</span>
                    <span class="mdb-kpi__value">{{ number_format($kpi['value']) }}</span>
                    <span class="mdb-kpi__foot">
                        @foreach ($kpi['foot'] as $foot_label => $foot_value)
                            <span>{{ $foot_label }}:</span>
                            <span class="mdb-delta mdb-delta--tone">{{ number_format($foot_value) }}</span>
                        @endforeach
                    </span>
                </div>
            @endforeach
        </div>

        <section class="mdb-card mb-3">
            <div class="mdb-card__head">
                <div class="mdb-card__heading">
                    <span class="mdb-card__heading-icon mdb-tone--teal"><i class="tio-wallet-outlined"></i></span>
                    <h2 class="mdb-card__title">{{ translate('Wallet info') }}</h2>
                </div>
            </div>
            <div class="mdb-card__body">
                <div class="mdb-kpis mdb-kpis--three">
                    <div class="mdb-kpi mdb-kpi--action mdb-kpi--wide mdb-tone--orange">
                        <span class="mdb-kpi__top">
                            <span class="mdb-kpi__icon"><i class="tio-money"></i></span>
                        </span>
                        <span class="mdb-kpi__label">{{ translate("Vendor's cash in hand") }}</span>
                        <span class="mdb-kpi__value">{{ \App\CentralLogics\Helpers::format_currency($wallet['collected_cash']) }}</span>
                        <div class="mdb-kpi__actions">
                            @if ($wallet['collected_cash'] > 0)
                                <button type="button" class="btn btn--primary text-nowrap"
                                        data-toggle="modal" data-target="#collect-cash">
                                    <i class="tio-money"></i> {{ translate('messages.Collect cash') }}
                                </button>
                            @else
                                <span class="d-inline-block" tabindex="0" data-toggle="tooltip" title="{{ translate('This vendor has no cash to collect') }}">
                                    <button type="button" class="btn btn--primary text-nowrap" disabled>
                                        <i class="tio-money"></i> {{ translate('messages.Collect cash') }}
                                    </button>
                                </span>
                            @endif
                        </div>
                    </div>
                    @foreach ($wallet_kpis as $kpi)
                        <div class="mdb-kpi mdb-tone--{{ $kpi['tone'] }}">
                            <span class="mdb-kpi__top">
                                <span class="mdb-kpi__icon"><i class="{{ $kpi['icon'] }}"></i></span>
                            </span>
                            <span class="mdb-kpi__label">{{ $kpi['label'] }}</span>
                            <span class="mdb-kpi__value {{ $kpi['value'] < 0 ? 'text-danger' : '' }}">{{ \App\CentralLogics\Helpers::format_currency($kpi['value']) }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        <div class="card" id="admin-vendor-stores">
            <div class="card-header border-0 py-2 search--button-wrapper">
                <ul class="nav nav-tabs border-0 nav--tabs mr-auto">
                    <li class="nav-item">
                        <a class="nav-link {{ $tab === 'stores' ? 'active' : '' }}" href="{{ route('admin.users.vendor.view', $vendor->id) }}">
                            {{ translate('Store list') }} ({{ $overview['stores']['approved'] }})
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link {{ $tab === 'requests' ? 'active' : '' }}" href="{{ route('admin.users.vendor.view', [$vendor->id, 'tab' => 'requests']) }}">
                            {{ translate('New store request') }} ({{ $overview['stores']['total'] - $overview['stores']['approved'] }})
                        </a>
                    </li>
                </ul>
                <form action="{{ url()->current() }}" method="GET">
                    <input type="hidden" name="tab" value="{{ $tab }}">
                    <div class="input--group input-group input-group-merge input-group-flush">
                        <input type="search" name="search" value="{{ request('search') }}" class="form-control" placeholder="{{ translate('Search by name') }}">
                        <button type="submit" class="btn btn--secondary"><i class="tio-search"></i></button>
                    </div>
                </form>
                @if($vendor->isApproved())
                    <a href="{{ route('admin.users.vendor.add-store', $vendor->id) }}" class="btn btn--primary">
                        <i class="tio-add-circle"></i> {{ translate('Add new') }}
                    </a>
                @endif
            </div>

            @if($stores->total() === 0 && ! request()->filled('search'))
                <div class="card-body empty-state">
                    <img class="empty-state__icon" src="{{ asset('public/assets/admin/img/empty.png') }}" alt="">
                    <h5 class="empty-state__title">{{ $tab === 'stores' ? translate('No stores added yet') : translate('No store requests') }}</h5>
                    <p class="empty-state__text">
                        {{ $tab === 'stores' ? translate('Stores this vendor runs will show up here.') : translate('Stores waiting for review will show up here.') }}
                    </p>
                </div>
            @else
                {{-- The vendor panel's store list table (Business > Stores): SL, a 40px logo beside the
                     name and module, fixed column widths, and the action column pinned to the right
                     edge so it lines up on every row however wide the table scrolls. --}}
                <div class="table-responsive datatable-custom">
                    <table class="table table-borderless table-thead-bordered table-nowrap table-align-middle card-table table--sticky-actions">
                        <thead class="thead-light">
                        <tr>
                            <th>{{ translate('messages.sl') }}</th>
                            <th>{{ translate('Store info') }}</th>
                            <th>{{ translate('Zone & address') }}</th>
                            @if($tab === 'stores')
                                <th>{{ translate('Business plan') }}</th>
                                <th class="text-center">{{ translate('Total item') }}</th>
                                <th class="text-center">{{ translate('messages.Orders') }}</th>
                                <th>{{ translate('Joined') }}</th>
                                <th>{{ translate('messages.Featured') }}</th>
                                <th>{{ translate('messages.Status') }}</th>
                            @else
                                <th>{{ translate('Date') }}</th>
                                <th class="text-center">{{ translate('Total item') }}</th>
                                <th>{{ translate('Approval status') }}</th>
                            @endif
                            <th class="text-center">{{ translate('messages.Action') }}</th>
                        </tr>
                        </thead>
                        <tbody>
                        @forelse($stores as $key => $store)
                            <tr>
                                <td>{{ $stores->firstItem() + $key }}</td>
                                <td>
                                    <div class="table-rest-info">
                                        <img class="img--60 rounded onerror-image" alt=""
                                             data-onerror-image="{{ asset('public/assets/admin/img/160x160/img1.jpg') }}"
                                             src="{{ $store->logo_full_url ?? asset('public/assets/admin/img/160x160/img1.jpg') }}">
                                        <div class="info">
                                            <div class="store-name-row">
                                                @if($tab === 'stores')
                                                    <a class="text--title" title="{{ $store->name }}"
                                                       href="{{ route('admin.store.view', [$store->id, 'module_id' => $store->module_id]) }}">{{ $store->name }}</a>
                                                @else
                                                    <span class="text--title" title="{{ $store->name }}">{{ $store->name }}</span>
                                                @endif
                                                @include('partials._verified_store_badge', ['store' => $store])
                                            </div>
                                            <div class="font-light">{{ $store->module?->module_name }} · #{{ $store->id }}</div>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <span class="d-block text-title">{{ $store->zone?->name ?? translate('messages.N/A') }}</span>
                                    <span class="d-block fs-12 text-muted text-truncate" title="{{ $store->address }}">{{ $store->address }}</span>
                                </td>
                                @if($tab === 'stores')
                                    <td>
                                        <span class="d-block text-truncate" title="{{ $rows[$store->id]['plan'] }}">{{ $rows[$store->id]['plan'] }}</span>
                                        @if($rows[$store->id]['planNote'])
                                            <span class="d-block fs-12 text-muted text-truncate">{{ $rows[$store->id]['planNote'] }}</span>
                                        @endif
                                    </td>
                                    <td class="text-center">
                                        {{ $rows[$store->id]['catalogue'] }}
                                        <span class="d-block fs-12 text-muted">{{ $rows[$store->id]['catalogueLabel'] }}</span>
                                    </td>
                                    <td class="text-center">{{ $store->orders_count }}</td>
                                    <td>
                                        <span class="d-block">{{ $rows[$store->id]['joined'] }}</span>
                                        <span class="d-block fs-12 text-muted" title="{{ $rows[$store->id]['joinedAt'] }}">{{ $rows[$store->id]['joinedAgo'] }}</span>
                                    </td>
                                    @foreach(['featured' => ['admin.store.featured', translate('Want to change this store\'s featured status?')],
                                              'status' => ['admin.store.status', translate('Want to change this store\'s status?')]] as $column => [$routeName, $message])
                                        <td>
                                            <label class="toggle-switch toggle-switch-sm mb-0" for="store-{{ $column }}-{{ $store->id }}">
                                                <input type="checkbox" class="toggle-switch-input status_change_alert" id="store-{{ $column }}-{{ $store->id }}"
                                                       data-url="{{ route($routeName, [$store->id, $store->{$column} ? 0 : 1]) }}" data-message="{{ $message }}"
                                                       {{ $store->{$column} ? 'checked' : '' }}>
                                                <span class="toggle-switch-label"><span class="toggle-switch-indicator"></span></span>
                                            </label>
                                        </td>
                                    @endforeach
                                @else
                                    <td>
                                        <span class="d-block">{{ translate('Requested') }}: {{ $rows[$store->id]['joined'] }}</span>
                                        @if($rows[$store->id]['deniedOn'])
                                            <span class="d-block fs-12 text-muted">{{ translate('Denied') }}: {{ $rows[$store->id]['deniedOn'] }}</span>
                                        @endif
                                    </td>
                                    <td class="text-center">
                                        {{ $rows[$store->id]['catalogue'] }}
                                        <span class="d-block fs-12 text-muted">{{ $rows[$store->id]['catalogueLabel'] }}</span>
                                    </td>
                                    <td>
                                        @if($store->isDenied())
                                            <span class="badge badge-soft-danger">{{ translate('Denied') }}</span>
                                        @else
                                            <span class="badge badge-soft-info">{{ translate('messages.Pending') }}</span>
                                        @endif
                                    </td>
                                @endif
                                <td>
                                    <div class="btn--container justify-content-center flex-nowrap">
                                        @if($tab === 'stores')
                                            <a class="btn btn-sm action-btn action-btn--view" title="{{ translate('View') }}"
                                               href="{{ route('admin.store.view', [$store->id, 'module_id' => $store->module_id]) }}">
                                                <i class="tio-visible-outlined"></i>
                                            </a>
                                            <a class="btn btn-sm action-btn action-btn--edit" title="{{ translate('Edit') }}"
                                               href="{{ route('admin.store.edit', [$store->id, 'module_id' => $store->module_id]) }}">
                                                <i class="tio-edit"></i>
                                            </a>
                                            @include('admin-views.vendor-management.partials._store_delete')
                                        @else
                                            <a class="btn btn-sm action-btn action-btn--view" href="javascript:" title="{{ translate('View') }}"
                                               data-drawer-url="{{ route('admin.users.vendor.store-drawer', $store->id) }}">
                                                <i class="tio-visible-outlined"></i>
                                            </a>
                                            <a class="btn btn-sm action-btn action-btn--edit form-alert" href="javascript:" title="{{ translate('Approve') }}"
                                               data-id="approve-store-{{ $store->id }}" data-message="{{ translate('Want to approve this store?') }}">
                                                <i class="tio-done"></i>
                                            </a>
                                            <form action="{{ route('admin.users.vendor.store-approve', $store->id) }}" method="post" id="approve-store-{{ $store->id }}" class="d-none">@csrf</form>
                                            @unless($store->isDenied())
                                                <a class="btn btn-sm action-btn action-btn--delete" href="javascript:" title="{{ translate('Deny') }}"
                                                   data-deny-url="{{ route('admin.users.vendor.store-deny', $store->id) }}"
                                                   data-deny-title="{{ translate('Deny The Store Request?') }}"
                                                   data-deny-text="{{ translate('Are you sure to deny the store request? After you deny it, you will find it in the denied list.') }}">
                                                    <i class="tio-clear"></i>
                                                </a>
                                            @else
                                                @include('admin-views.vendor-management.partials._store_delete')
                                            @endunless
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="{{ $tab === 'stores' ? 10 : 7 }}" class="text-center py-5">{{ translate('No data found') }}</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                @if(count($stores) !== 0)
                    <hr>
                @endif
                <div class="page-area">
                    {!! $stores->links() !!}
                </div>
            @endif
        </div>
        @endif
    </div>

    @include('admin-views.vendor-management.partials._drawer_and_deny')

    {{-- Cash in hand is the vendor's, so this is where it is collected. The same post the
         collect-cash screen makes, named straight at this vendor. --}}
    <div class="modal fade" id="collect-cash" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header modal-header--pro">
                    <span class="modal-header__icon" aria-hidden="true"><i class="tio-money"></i></span>
                    <h5 class="modal-title">{{ translate('messages.Collect cash') }}</h5>
                    <button type="button" class="close modal-header__close" data-dismiss="modal" aria-label="{{ translate('Close') }}"><span class="tio-clear" aria-hidden="true"></span></button>
                </div>
                <div class="modal-body">
                    <form action="{{ route('admin.transactions.account-transaction.store') }}" method="post" id="collect_cash_form">
                        @csrf
                        <input type="hidden" name="type" value="store">
                        <input type="hidden" name="vendor_id" value="{{ $vendor->id }}">
                        <div class="form-group">
                            <label class="input-label" for="collect_method">{{ translate('Payment method') }} <span class="text-danger">*</span></label>
                            <input class="form-control" type="text" name="method" id="collect_method" required maxlength="191"
                                   placeholder="{{ translate('Ex').': '.translate('Card') }}">
                        </div>
                        <div class="form-group">
                            <label class="input-label" for="collect_ref">{{ translate('messages.reference') }}</label>
                            <input class="form-control" type="text" name="ref" id="collect_ref" maxlength="191">
                        </div>
                        <div class="form-group">
                            <label class="input-label" for="collect_amount">{{ translate('Amount') }} <span class="text-danger">*</span></label>
                            {{-- max is what the vendor is actually holding; the server refuses more. --}}
                            <input class="form-control" type="number" name="amount" id="collect_amount" required
                                   min="0.01" step="0.01" max="{{ $wallet['collected_cash'] }}"
                                   placeholder="{{ translate('Ex').': 1000' }}">
                        </div>
                        <div class="btn--container justify-content-end">
                            <button type="button" class="btn btn--reset" data-dismiss="modal">{{ translate('messages.Cancel') }}</button>
                            <button type="submit" class="btn btn--primary"><i class="tio-checkmark-circle-outlined"></i> {{ translate('Submit') }}</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('script_2')
    <script>
        "use strict";
        $('#collect_cash_form').on('submit', function (e) {
            e.preventDefault();
            $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') } });
            $.post({
                url: @json(route('admin.transactions.account-transaction.store')),
                data: new FormData(this),
                cache: false,
                contentType: false,
                processData: false,
                success: function (data) {
                    if (data.errors) {
                        data.errors.forEach(error => toastr.error(error.message));
                        return;
                    }
                    toastr.success(@json(translate('messages.Transaction saved')));
                    setTimeout(() => location.reload(), 1500);
                },
                error: () => toastr.error(@json(translate('messages.Something went wrong'))),
            });
        });
    </script>
@endpush
