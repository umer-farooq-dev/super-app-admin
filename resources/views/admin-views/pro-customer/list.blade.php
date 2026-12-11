@extends('layouts.admin.app')

@section('title', translate('Pro customer'))
@section('pro_customer_list', 'active')


@section('content')

@php
    $filtered = request()->hasAny(['plan_id', 'subscription_status', 'dates']);
    $status_labels = ['active' => translate('messages.Active'), 'expired' => translate('messages.Expired'), 'canceled' => translate('Canceled')];

    $plan_breakdown = function (string $title, array $values, bool $money = false) use ($plans) {
        $rows = $plans->map(function ($plan) use ($values, $money) {
            $value = $money
                ? \App\CentralLogics\Helpers::format_currency((float) ($values[$plan->id] ?? 0))
                : number_format((int) ($values[$plan->id] ?? 0));

            return '<span class="d-flex justify-content-between gap-3"><span>' . e($plan->plan_name) . '</span><b>' . e($value) . '</b></span>';
        })->implode('');

        return '<div class="text-start"><b>' . e($title) . '</b>' . $rows . '</div>';
    };

    $subscriber_cards = [
        [
            'label' => translate('Total subscriber'), 'color' => 'text-info', 'icon' => 'customer-g.png',
            'value' => number_format((int) $stats['total']),
            'hint' => $plan_breakdown(translate('Subscribers by plan'), $stats['plan_wise']['total'] ?? []),
        ],
        [
            'label' => translate('Active subscriber'), 'color' => 'text-success', 'icon' => 'customer-a.png',
            'value' => number_format((int) $stats['active']),
            'hint' => $plan_breakdown(translate('Subscribers by plan'), $stats['plan_wise']['active'] ?? []),
        ],
        [
            'label' => translate('Inactive subscriber'), 'color' => 'text-danger', 'icon' => 'customer-inactive.png',
            'value' => number_format((int) $stats['inactive']),
            'hint' => $plan_breakdown(translate('Subscribers by plan'), $stats['plan_wise']['inactive'] ?? []),
        ],
        [
            'label' => translate('New subscriber'), 'color' => 'text-warning', 'icon' => 'customer-add.png',
            'value' => number_format((int) $stats['new']),
            'hint' => e(translate('Active subscribers who joined recently')) . '<br>'
                . e(translate('Joined within') . ': ' . \Carbon\CarbonInterval::months(2)->forHumans()),
        ],
    ];

    $earned_recent_label = translate('Earned') . ' (' . \Carbon\CarbonInterval::days(30)->forHumans(['skip' => 'week']) . ')';
@endphp

<div class="content container-fluid">
    <div class="page-header">
        <div class="d-flex flex-wrap justify-content-between align-items-start">
            <div>
                <h1 class="page-header-title">
                    <i class="tio-star"></i>
                    <span>{{ translate('Pro customer') }}</span>
                </h1>
            </div>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-4">
                    <div class="card h-100 border-0 bg-icon-primary rounded">
                        <div class="card-body text-center d-flex flex-column justify-content-center align-items-center">
                            <h2 class="cash--title mb-2">{{ \App\CentralLogics\Helpers::format_currency($stats['total_earned']) }}</h2>
                            <p class="fs-14 text-title mb-20">
                                {{ translate('Total earned') }}
                                <i class="tio-info-outined text-info" tabindex="0" data-toggle="tooltip" data-placement="top" data-html="true"
                                   title="{{ $plan_breakdown(translate('Earned by plan'), $stats['plan_wise']['earned'] ?? [], true) }}"></i>
                            </p>
                            <div class="d-flex align-items-center justify-content-center flex-wrap gap-2 bg-white rounded px-4 py-2">
                                <span class="fs-14 text-title">
                                    {{ $earned_recent_label }}
                                    <i class="tio-info-outined text-info" tabindex="0" data-toggle="tooltip" data-placement="top" data-html="true"
                                       title="{{ $plan_breakdown(translate('Earned by plan'), $stats['plan_wise']['earned_last_30'] ?? [], true) }}"></i>
                                </span>
                                <strong class="fs-16 text-success">{{ \App\CentralLogics\Helpers::format_currency($stats['earned_last_30']) }}</strong>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-md-8">
                    <div class="row g-3">
                        @foreach ($subscriber_cards as $card)
                            <div class="col-sm-6">
                                <div class="resturant-card bg--secondary">
                                    <h4 class="title {{ $card['color'] }}">{{ $card['value'] }}</h4>
                                    <div class="subtitle">
                                        {{ $card['label'] }}
                                        <i class="tio-info-outined text-info" tabindex="0" data-toggle="tooltip" data-placement="top" data-html="true"
                                           title="{{ $card['hint'] }}"></i>
                                    </div>
                                    <div class="resturant-icon w-45px max-w-1000 h-45px bg-white rounded-circle d-center min-w-45px">
                                        <img width="20" height="20" src="{{ asset('public/assets/admin/img/' . $card['icon']) }}" alt="{{ $card['label'] }}">
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header w-100 gap-2 justify-content-between flex-wrap pt-4 border-0">
            <div class="js-nav-scroller hs-nav-scroller-horizontal mb-0">
                <ul class="nav nav-tabs border-0 nav--tabs nav--pills nav--theme-version">
                    <li class="nav-item">
                        <a class="nav-link text-capitalize {{ !request('tab') || request('tab') === 'all' ? 'active' : '' }}"
                            href="{{ route('admin.pro-customer.list', array_merge(request()->except('tab', 'page'), ['tab' => 'all'])) }}">
                            {{ translate('All') }}
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link text-capitalize {{ request('tab') === 'active' ? 'active' : '' }}"
                            href="{{ route('admin.pro-customer.list', array_merge(request()->except('tab', 'page'), ['tab' => 'active'])) }}">
                            {{ translate('messages.Active') }}
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link text-capitalize {{ request('tab') === 'expired' ? 'active' : '' }}"
                            href="{{ route('admin.pro-customer.list', array_merge(request()->except('tab', 'page'), ['tab' => 'expired'])) }}">
                            {{ translate('messages.Expired') }} / {{ translate('Canceled') }}
                        </a>
                    </li>
                </ul>
            </div>

            <div class="search--button-wrapper gap-2 justify-content-lg-end">
                <form class="search-form mr-auto" method="get" action="{{ route('admin.pro-customer.list') }}">
                    @foreach(request()->except('search', 'page') as $k => $v)
                        <input type="hidden" name="{{ $k }}" value="{{ is_array($v) ? implode(',', $v) : $v }}">
                    @endforeach
                    <div class="input-group input--group">
                        <input id="datatableSearch" type="search" name="search" value="{{ request('search') }}"
                            class="form-control" placeholder="{{ translate('Search by ID, customer or plan') }}" aria-label="Search">
                        <button type="submit" class="btn btn--secondary"><i class="tio-search"></i></button>
                    </div>
                </form>

                <a class="btn btn-sm btn-white min-height-40 filter-button-show offcanvas-trigger position-relative"
                    data-target="#pro-customer-list-offcanvas" href="javascript:;">
                    <i class="tio-tune-horizontal mr-1"></i> {{ translate('messages.Filter') }}
                    @if($filtered)
                        <span class="badge badge-success badge-pill position-absolute" style="top:-6px;right:-6px;min-width:16px;height:16px;font-size:10px;padding:2px 4px;">&nbsp;</span>
                    @endif
                </a>

                <div class="hs-unfold">
                    <a class="js-hs-unfold-invoker btn btn-sm btn-white dropdown-toggle min-height-40" href="javascript:;"
                        data-hs-unfold-options='{
                                "target": "#proCustomerExportDropdown",
                                "type": "css-animation"
                            }'>
                        <i class="tio-download-to mr-1"></i> {{ translate('messages.Export') }}
                    </a>

                    <div id="proCustomerExportDropdown"
                        class="hs-unfold-content dropdown-unfold dropdown-menu dropdown-menu-sm-right">
                        <span class="dropdown-header">{{ translate('messages.Download options') }}</span>
                        <a id="export-excel" class="dropdown-item" href="{{ route('admin.pro-customer.export', ['type' => 'excel', request()->getQueryString()]) }}">
                            <img class="avatar avatar-xss avatar-4by3 mr-2"
                                src="{{ asset('public/assets/admin') }}/svg/components/excel.svg"
                                alt="Image Description">
                            Excel
                        </a>
                        <a id="export-csv" class="dropdown-item" href="{{ route('admin.pro-customer.export', ['type' => 'csv', request()->getQueryString()]) }}">
                            <img class="avatar avatar-xss avatar-4by3 mr-2"
                                src="{{ asset('public/assets/admin') }}/svg/components/placeholder-csv-format.svg"
                                alt="Image Description">
                            CSV
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <div class="px-xxl-20 px-3">
            <div class="table-responsive datatable-custom">
                <table class="table table-hover table-borderless table-thead-bordered table-nowrap table-align-middle card-table table--sticky-actions">
                    <thead class="thead-light">
                        <tr>
                            <th class="border-0 text-capitalize">{{ translate('Customer information') }}</th>
                            <th class="border-0 text-capitalize">{{ translate('Plan name') }}</th>
                            <th class="border-0 text-capitalize">{{ translate('Plan validity') }}</th>
                            <th class="border-0 text-capitalize col--numeric">{{ translate('Plan price') }}</th>
                            <th class="border-0 text-center text-capitalize">{{ translate('messages.Status') }}</th>
                            <th class="border-0 text-center text-capitalize">
                                <div class="d-flex align-items-center gap-1 justify-content-center">
                                    {{ translate('messages.Total orders') }}
                                    <span data-toggle="tooltip" data-placement="right"
                                        data-original-title="{{ translate('messages.Orders placed during this subscription') }}">
                                        <i class="tio-info fs-14 text-muted"></i>
                                    </span>
                                </div>
                            </th>
                            <th class="border-0 text-center text-capitalize">{{ translate('messages.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($subscriptions as $sub)
                            @php($user = $sub->user)
                            <tr>
                                <td>
                                    <div class="d-flex align-items-center gap-2 min-w-220 max-w-220px">
                                        @include('partials._user-avatar', [
                                            'imageUrl'    => $user?->image_full_url,
                                            'proStatus'   => $user?->pro_status ?? true,
                                            'size'        => 40,
                                            'placeholder' => asset('public/assets/admin/img/placeholder.png'),
                                            'alt'         => $user?->f_name,
                                        ])
                                        <div>
                                            @if($user)
                                                @php($fullName = trim(($user->f_name ?? '') . ' ' . ($user->l_name ?? '')))
                                                <a href="{{ route('admin.users.customer.subscription-plan', $user->id) }}"
                                                    class="text-dark fw-500 text-hover-primary max-w-215px min-w-135px text-wrap line--limit-1"
                                                    title="{{ $fullName ?: translate('messages.N/A') }}">
                                                    {{ $fullName ? \Illuminate\Support\Str::limit($fullName, 25) : translate('messages.N/A') }}
                                                </a>
                                                <div class="fs-12 text-body-light">
                                                    <a class="gray-dark text-hover-primary" href="mailto:{{ $user->email }}" title="{{ $user->email }}">{{ \Illuminate\Support\Str::limit($user->email, 25) }}</a>
                                                </div>
                                                <div class="fs-12 text-body-light">{{ $user->phone }}</div>
                                            @else
                                                <span class="text-muted">{{ translate('messages.N/A') }}</span>
                                            @endif
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <span class="d-block text-title font-semibold line--limit-1 max-w-220px" title="{{ $sub->plan_name }}">{{ $sub->plan_name }}</span>
                                    <small class="d-block text-muted">ID #{{ $sub->id }}</small>
                                </td>
                                <td>
                                    <div class="table-lines">
                                        <span class="table-lines__line">{{ translate('Starts') }}: <span class="table-lines__value">{{ $sub->start_at ? \App\CentralLogics\Helpers::time_date_format($sub->start_at) : translate('messages.N/A') }}</span></span>
                                        <span class="table-lines__line">{{ translate('Ends') }}: <span class="table-lines__value">{{ $sub->end_at ? \App\CentralLogics\Helpers::time_date_format($sub->end_at) : translate('messages.N/A') }}</span></span>
                                        @if($sub->end_at)
                                            <span class="table-lines__line {{ $sub->status === 'active' && $sub->end_at->isFuture() && $sub->end_at->lte(now()->addDays(7)) ? 'text-warning' : '' }}">
                                                {{ $sub->end_at->isFuture() ? translate('Expires') : translate('Ended') }}: {{ $sub->end_at->diffForHumans() }}
                                            </span>
                                        @endif
                                    </div>
                                </td>
                                <td class="text-dark col--numeric">
                                    @if($sub->plan_type === 'free_trial')
                                        <span class="badge badge-soft-success">{{ translate('Free trial') }}</span>
                                    @else
                                        {{ \App\CentralLogics\Helpers::format_currency($sub->plan_price) }}
                                    @endif
                                </td>
                                <td class="text-center">
                                    <span class="badge {{ $sub->status === 'active' ? 'badge-soft-success' : ($sub->status === 'expired' ? 'badge-soft-danger' : 'badge-soft-secondary') }} text-capitalize">
                                        {{ $status_labels[$sub->status] ?? $sub->status }}
                                    </span>
                                    <small class="d-block text-muted mt-1">{{ translate('Auto renew') }}: {{ $sub->auto_renew ? translate('on') : translate('off') }}</small>
                                </td>
                                <td class="text-center {{ $sub->total_orders ? 'text-title' : 'text-muted' }}">{{ $sub->total_orders ?? 0 }}</td>
                                <td>
                                    <div class="d-flex gap-2 justify-content-center">
                                        @if($user)
                                            <a class="btn action-btn action-btn--view"
                                                href="{{ route('admin.users.customer.subscription-plan', $user->id) }}"
                                                title="{{ translate('messages.View Subscription Plan') }}">
                                                <i class="tio-visible-outlined"></i>
                                            </a>
                                        @endif
                                        @if($sub->status === 'active' || $sub->status === 'expired')
                                            <a class="btn action-btn action-btn--delete form-alert"
                                                href="javascript:"
                                                data-id="pro-sub-cancel-{{ $sub->id }}"
                                                data-message="{{ translate('Want to cancel this subscription?') }}"
                                                title="{{ translate('Cancel subscription') }}">
                                                <i class="tio-clear-circle-outlined"></i>
                                            </a>
                                            <form action="{{ route('admin.pro-customer.subscription.cancel', $sub->id) }}"
                                                method="post" id="pro-sub-cancel-{{ $sub->id }}">
                                                @csrf
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @if($subscriptions->isEmpty())
            <div class="empty--data text-center py-5 my-4 bg-light2 rounded mx-3">
                <img src="{{ asset('public/assets/admin/img/empty.png') }}" alt="empty" style="max-width:140px;" class="mb-3">
                <h5 class="fs-16 mb-1 text-capitalize">{{ translate('No data found') }}</h5>
            </div>
        @endif

        <div class="page-area mt-3 px-3 pb-3">{!! $subscriptions->withQueryString()->links() !!}</div>
    </div>
</div>

<div id="pro-customer-list-offcanvas" class="custom-offcanvas d-flex flex-column justify-content-between" style="--offcanvas-width: 480px">
    <div>
        <form id="pro-sub-filter-form" action="{{ route('admin.pro-customer.list') }}" method="GET">
            @if(request('tab'))<input type="hidden" name="tab" value="{{ request('tab') }}">@endif
            @if(request('search'))<input type="hidden" name="search" value="{{ request('search') }}">@endif
            <div class="custom-offcanvas-header bg-light d-flex justify-content-between align-items-center">
                <div class="px-3 py-3 d-flex justify-content-between w-100">
                    <h2 class="mb-0 fs-18 text-title font-medium text-capitalize">{{ translate('messages.Filter') }}</h2>
                    <button type="button" class="btn-close w-25px h-25px border rounded-circle d-center bg--secondary offcanvas-close fz-15px p-0" aria-label="Close">&times;</button>
                </div>
            </div>
            <div class="custom-offcanvas-body p-20">
                <div class="d-flex flex-column gap-20px">
                    <div class="bg-light p-xxl-20 p-3 rounded">
                        <div class="mb-20">
                            <label class="form-label fw-400 text-capitalize">{{ translate('messages.Validity Date Range') }}</label>
                            <div class="position-relative bg-white rounded">
                                <i class="tio-calendar-month icon-absolute-on-right"></i>
                                <input type="text" class="form-control h-45 position-relative bg-transparent"
                                    name="dates" value="{{ request('dates') }}" placeholder="{{ translate('Select date') }}"
                                    data-no-global-daterangepicker>
                            </div>
                        </div>
                        <div class="mb-20">
                            <label class="form-label fw-400 text-capitalize">{{ translate('messages.Plan') }}</label>
                            <select name="plan_id" class="form-control js-select2-custom">
                                <option value="">{{ translate('messages.All Plans') }}</option>
                                @foreach($plans as $plan)
                                    <option value="{{ $plan->id }}" {{ request('plan_id') == $plan->id ? 'selected' : '' }}>{{ $plan->plan_name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="form-label fw-400 text-capitalize">{{ translate('Subscription status') }}</label>
                            <select name="subscription_status" class="form-control js-select2-custom">
                                <option value="">{{ translate('All') }}</option>
                                <option value="active" {{ request('subscription_status') === 'active' ? 'selected' : '' }}>{{ translate('messages.Active') }}</option>
                                <option value="expired" {{ request('subscription_status') === 'expired' ? 'selected' : '' }}>{{ translate('messages.Expired') }}</option>
                                <option value="canceled" {{ request('subscription_status') === 'canceled' ? 'selected' : '' }}>{{ translate('Canceled') }}</option>
                            </select>
                        </div>
                    </div>
                </div>
            </div>
        </form>
    </div>
    <div class="align-items-center bg-white bottom-0 d-flex gap-3 justify-content-center offcanvas-footer p-3 position-sticky">
        <a href="{{ route('admin.pro-customer.list') }}" class="btn w-100 btn--reset offcanvas-close text-capitalize"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</a>
        <button type="submit" form="pro-sub-filter-form" class="btn w-100 btn--primary text-capitalize"><i class="tio-filter-list"></i> {{ translate('messages.Apply') }}</button>
    </div>
</div>
<div id="offcanvasOverlay" class="offcanvas-overlay"></div>
@endsection

@push('script_2')
<script>"use strict";
$(function () {
    if ($.fn.daterangepicker) {
        $('input[name="dates"]').daterangepicker({
            autoUpdateInput: false,
            opens: 'left',
            locale: { format: 'MM/DD/YYYY', cancelLabel: 'Clear' }
        });
        $('input[name="dates"]').on('apply.daterangepicker', function (ev, picker) {
            $(this).val(picker.startDate.format('MM/DD/YYYY') + ' - ' + picker.endDate.format('MM/DD/YYYY'));
        });
        $('input[name="dates"]').on('cancel.daterangepicker', function () {
            $(this).val('');
        });
    }
});
</script>
@endpush
