@extends('layouts.admin.app')

@section('title', translate('Item campaign details'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/view-pages/item-detail.css') }}">
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/view-pages/campaign-item-view.css') }}?v={{ @filemtime(public_path('assets/admin/css/view-pages/campaign-item-view.css')) }}">
@endpush

@section('content')
    @php
        $module_type = $campaign->module?->module_type;
        $has_stock = (bool) config('module.'.$module_type.'.stock');
        $has_veg = (bool) config('module.'.$module_type.'.veg_non_veg');
        $has_addon = (bool) config('module.'.$module_type.'.add_on');
        $has_nutrition = (bool) config('module.'.$module_type.'.nutrition');
        $has_allergy = (bool) config('module.'.$module_type.'.allergy');
        $has_generic = (bool) config('module.'.$module_type.'.generic_name');

        $discount_amount = \App\CentralLogics\Helpers::discount_calculate($campaign, $campaign->price);
        $final_price = max($campaign->price - $discount_amount, 0);
        $discount_label = $campaign->discount_type == 'percent'
            ? rtrim(rtrim(number_format($campaign->discount, 2, '.', ''), '0'), '.').'%'
            : \App\CentralLogics\Helpers::format_currency($discount_amount);
        $category_name = $campaign->category?->parent?->name ?? $campaign->category?->name;
        $sub_category_name = $campaign->category?->parent ? $campaign->category?->name : null;
        $stock = max((int) $campaign->stock, 0);
        $store_label = \App\CentralLogics\Helpers::moduleStoreLabel();

        $today = \Carbon\Carbon::now()->startOfDay();
        $starts = $campaign->start_date?->copy()->startOfDay();
        $ends = $campaign->end_date?->copy()->startOfDay();
        $lifecycle = match (true) {
            ! $starts || ! $ends => null,
            $today->lt($starts) => 'scheduled',
            $today->gt($ends) => 'ended',
            default => 'running',
        };
        $lifecycle_labels = [
            'running' => translate('messages.Running'),
            'scheduled' => translate('messages.Scheduled'),
            'ended' => translate('messages.Ended'),
        ];
        $lifecycle_tones = ['running' => 'ok', 'scheduled' => 'wait', 'ended' => 'muted'];
        $total_days = $starts && $ends ? $starts->diffInDays($ends) + 1 : 0;
        $elapsed_days = match ($lifecycle) {
            'running' => $starts->diffInDays($today) + 1,
            'ended' => $total_days,
            default => 0,
        };
        $progress = $total_days ? (int) round($elapsed_days * 100 / $total_days) : 0;
        $days_to_end = $ends ? (int) $today->diffInDays($ends, false) : null;

        $order_status_labels = [
            'pending' => translate('Pending'),
            'confirmed' => translate('messages.confirmed'),
            'accepted' => translate('Accepted'),
            'processing' => translate('Processing'),
            'handover' => translate('messages.handover'),
            'picked_up' => translate('Out for delivery'),
            'delivered' => translate('Delivered'),
            'canceled' => translate('Canceled'),
            'failed' => translate('Payment failed'),
            'refund_requested' => translate('messages.Refund requested'),
            'refunded' => translate('Refunded'),
            'refund_request_canceled' => translate('messages.Refund request canceled'),
        ];
        $order_status_badges = [
            'pending' => 'badge-soft-primary',
            'confirmed' => 'badge-soft-info',
            'accepted' => 'badge-soft-info',
            'processing' => 'badge-soft-warning',
            'handover' => 'badge-soft-warning',
            'picked_up' => 'badge-soft-warning',
            'delivered' => 'badge-soft-success',
            'canceled' => 'badge-soft-danger',
            'failed' => 'badge-soft-danger',
            'refund_requested' => 'badge-soft-warning',
            'refunded' => 'badge-soft-info',
            'refund_request_canceled' => 'badge-soft-secondary',
        ];
        $payment_status_labels = [
            'paid' => translate('messages.paid'),
            'partially_paid' => translate('messages.Partially paid'),
        ];
        $payment_status_badges = [
            'paid' => 'badge-soft-success',
            'partially_paid' => 'badge-soft-warning',
        ];
    @endphp

    <div class="content container-fluid idt cmv">
        <div class="page-header">
            <div class="row align-items-center g-2">
                <div class="col-md-8 col-12">
                    <h1 class="page-header-title text-break">
                        <span class="page-header-icon">
                            <img src="{{ asset('public/assets/admin/img/product.png') }}" alt="">
                        </span>
                        <span>{{ $campaign->title }}</span>
                    </h1>
                    <div class="idt-pills">
                        @if($lifecycle)
                            <span class="idt-pill idt-pill--{{ $lifecycle_tones[$lifecycle] }}">
                                <i class="{{ $lifecycle === 'running' ? 'tio-play-circle-outlined' : ($lifecycle === 'scheduled' ? 'tio-time' : 'tio-checkmark-circle-outlined') }}"></i>
                                {{ $lifecycle_labels[$lifecycle] }}
                            </span>
                        @endif
                        <span class="idt-pill idt-pill--{{ $campaign->status ? 'ok' : 'muted' }}">
                            <i class="{{ $campaign->status ? 'tio-checkmark-circle-outlined' : 'tio-invisible' }}"></i>
                            {{ $campaign->status ? translate('messages.Active') : translate('messages.Inactive') }}
                        </span>
                        @if($has_veg)
                            <span class="idt-pill idt-pill--muted">{{ $campaign->veg ? translate('Veg') : translate('Non veg') }}</span>
                        @endif
                        <span class="idt-pill idt-pill--muted">#{{ $campaign->id }}</span>
                    </div>
                </div>
                <div class="col-md-4 col-12">
                    <div class="idt-actions">
                        <a class="btn btn--primary" href="{{ route('admin.campaign.edit', ['item', $campaign->id]) }}">
                            <i class="tio-edit"></i> {{ translate('messages.Edit information') }}
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-2">
            <div class="col-lg-8 col-12">
                <div class="card mb-3">
                    <div class="idt-hero">
                        <div>
                            <img class="cmv-hero__img onerror-image" src="{{ $campaign->image_full_url }}"
                                 data-onerror-image="{{ asset('public/assets/admin/img/900x400/img1.jpg') }}" alt="{{ $campaign->title }}">
                        </div>
                        <div class="idt-hero__body">
                            <h2 class="idt-hero__title">{{ $campaign->title }}</h2>
                            <span class="idt-hero__label">{{ translate('messages.Description') }}</span>
                            <p class="idt-hero__desc idt-hero__desc--clamped">{{ strip_tags($campaign->description) }}</p>
                            <button type="button" class="idt-hero__desc-toggle">{{ translate('See more') }}</button>

                            <div class="idt-price">
                                <span class="idt-price__now">{{ \App\CentralLogics\Helpers::format_currency($final_price) }}</span>
                                @if($discount_amount > 0)
                                    <span class="idt-price__was"><del>{{ \App\CentralLogics\Helpers::format_currency($campaign->price) }}</del></span>
                                    <span class="idt-price__off">-{{ $discount_label }}</span>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card mb-3">
                    <div class="idt-card__head">
                        <h2 class="idt-card__title">{{ translate('Campaign schedule') }}</h2>
                    </div>
                    <div class="cmv-schedule">
                        <div class="cmv-schedule__dates">
                            <div class="cmv-schedule__point">
                                <span class="cmv-schedule__label">{{ translate('messages.Campaign starts from') }}</span>
                                <span class="cmv-schedule__value">{{ $campaign->start_date ? \App\CentralLogics\Helpers::date_format($campaign->start_date) : translate('messages.N/A') }}</span>
                            </div>
                            <span class="cmv-schedule__arrow" aria-hidden="true"><i class="tio-arrow-forward"></i></span>
                            <div class="cmv-schedule__point">
                                <span class="cmv-schedule__label">{{ translate('messages.Campaign ends at') }}</span>
                                <span class="cmv-schedule__value">{{ $campaign->end_date ? \App\CentralLogics\Helpers::date_format($campaign->end_date) : translate('messages.N/A') }}</span>
                            </div>
                            <div class="cmv-schedule__point">
                                <span class="cmv-schedule__label">{{ translate('Daily available time') }}</span>
                                <span class="cmv-schedule__value text-uppercase">
                                    {{ $campaign->start_time?->format(config('timeformat')) }} - {{ $campaign->end_time?->format(config('timeformat')) }}
                                </span>
                            </div>
                        </div>

                        @if($lifecycle)
                            <div class="cmv-progress {{ $lifecycle === 'ended' ? 'cmv-progress--ended' : '' }}">
                                <span class="cmv-progress__track" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $progress }}">
                                    <span class="cmv-progress__fill" style="inline-size: {{ $progress }}%"></span>
                                </span>
                                <span class="cmv-progress__meta">
                                    <span>
                                        @if($lifecycle === 'scheduled')
                                            {{ translate('Starts') }} {{ $starts->diffForHumans($today, \Carbon\CarbonInterface::DIFF_RELATIVE_TO_NOW) }}
                                        @elseif($days_to_end === 0)
                                            {{ translate('Ends today') }}
                                        @elseif($days_to_end === 1)
                                            {{ translate('Ends tomorrow') }}
                                        @elseif($days_to_end === -1)
                                            {{ translate('Ended yesterday') }}
                                        @elseif($days_to_end > 1)
                                            {{ translate('Ends') }} {{ $ends->diffForHumans($today, \Carbon\CarbonInterface::DIFF_RELATIVE_TO_NOW) }}
                                        @else
                                            {{ translate('Ended') }} {{ $ends->diffForHumans($today, \Carbon\CarbonInterface::DIFF_RELATIVE_TO_NOW) }}
                                        @endif
                                    </span>
                                    <strong>{{ $progress }}%</strong>
                                </span>
                            </div>
                        @endif
                    </div>
                </div>

                <div class="card mb-3">
                    <div class="idt-card__head">
                        <h2 class="idt-card__title">{{ translate('Item details') }}</h2>
                    </div>
                    <div class="idt-specs">
                        <div class="idt-spec">
                            <span class="idt-spec__label">{{ translate('messages.Category') }}</span>
                            <span class="idt-spec__value">{{ $category_name ?? translate('messages.uncategorize') }}</span>
                        </div>
                        @if($sub_category_name)
                            <div class="idt-spec">
                                <span class="idt-spec__label">{{ translate('Subcategory') }}</span>
                                <span class="idt-spec__value">{{ $sub_category_name }}</span>
                            </div>
                        @endif
                        <div class="idt-spec">
                            <span class="idt-spec__label">{{ translate('Unit price') }}</span>
                            <span class="idt-spec__value">{{ \App\CentralLogics\Helpers::format_currency($campaign->price) }}</span>
                        </div>
                        <div class="idt-spec">
                            <span class="idt-spec__label">{{ translate('Discount') }}</span>
                            <span class="idt-spec__value">{{ $campaign->discount > 0 ? $discount_label : translate('messages.No discount') }}</span>
                        </div>
                        @if($has_stock)
                            <div class="idt-spec">
                                <span class="idt-spec__label">{{ translate('messages.Total stock') }}</span>
                                <span class="idt-spec__value">{{ $stock }}</span>
                            </div>
                            @if($campaign->unit)
                                <div class="idt-spec">
                                    <span class="idt-spec__label">{{ translate('Unit') }}</span>
                                    <span class="idt-spec__value">{{ $campaign->unit->unit }}</span>
                                </div>
                            @endif
                        @endif
                        @if($campaign->maximum_cart_quantity)
                            <div class="idt-spec">
                                <span class="idt-spec__label">{{ translate('messages.Maximum cart quantity') }}</span>
                                <span class="idt-spec__value">{{ $campaign->maximum_cart_quantity }}</span>
                            </div>
                        @endif
                    </div>
                </div>

                @include('admin-views.product.partials._detail-options', [
                    'food_variations' => $module_type === 'food'
                        ? \App\CentralLogics\Helpers::decodeJsonToArray($campaign->food_variations)
                        : [],
                    'variations' => $module_type === 'food'
                        ? []
                        : \App\CentralLogics\Helpers::decodeJsonToArray($campaign->variations),
                    'addons' => $has_addon
                        ? \App\CentralLogics\Helpers::addons_by_ids(\App\CentralLogics\Helpers::decodeJsonToArray($campaign->add_ons))
                        : collect(),
                    'chip_groups' => [
                        ['label' => translate('messages.Nutrition'), 'values' => $has_nutrition ? $campaign->nutritions->pluck('nutrition') : collect()],
                        ['label' => translate('messages.Allergy'), 'values' => $has_allergy ? $campaign->allergies->pluck('allergy') : collect()],
                        ['label' => translate('Generic name'), 'values' => $has_generic ? $campaign->generic->pluck('generic_name') : collect()],
                    ],
                ])
            </div>

            <div class="col-lg-4 col-12">
                <div class="card mb-3">
                    <div class="idt-metrics">
                        <div class="idt-metric">
                            <span class="idt-metric__value">{{ $orders->total() }}</span>
                            <span class="idt-metric__label">{{ translate('messages.Orders') }}</span>
                        </div>
                        @if($has_stock)
                            <div class="idt-metric idt-metric--{{ $stock === 0 ? 'danger' : ($stock <= 10 ? 'warn' : 'ok') }}">
                                <span class="idt-metric__value">{{ $stock }}</span>
                                <span class="idt-metric__label">{{ translate('messages.In stock') }}</span>
                            </div>
                        @else
                            <div class="idt-metric">
                                <span class="idt-metric__value">{{ $total_days }}</span>
                                <span class="idt-metric__label">{{ translate('Total days') }}</span>
                            </div>
                        @endif
                    </div>
                </div>

                <div class="card mb-3">
                    <div class="idt-card__head">
                        <h2 class="idt-card__title">{{ $store_label }}</h2>
                    </div>
                    <div class="card-body">
                        @if($campaign->store)
                            <a class="idt-store" href="{{ route('admin.store.view', [$campaign->store->id]) }}">
                                <img class="idt-store__logo onerror-image"
                                     src="{{ $campaign->store->logo_full_url }}"
                                     data-onerror-image="{{ asset('public/assets/admin/img/160x160/img1.jpg') }}"
                                     alt="{{ $campaign->store->name }}">
                                <span class="idt-store__body">
                                    <span class="idt-store__name">{{ $campaign->store->name }}</span>
                                    @if($campaign->store->zone)
                                        <span class="idt-store__meta"><i class="tio-poi-outlined"></i> {{ $campaign->store->zone->name }}</span>
                                    @endif
                                </span>
                            </a>
                        @else
                            <p class="idt-blank">{{ translate('messages.Store deleted') }}</p>
                        @endif

                        <div class="idt-facts">
                            <div class="idt-fact">
                                <span class="idt-fact__label">{{ translate('messages.Module') }}</span>
                                <span class="idt-fact__value">{{ $campaign->module?->module_name }}</span>
                            </div>
                            <div class="idt-fact">
                                <span class="idt-fact__label">{{ translate('messages.Added') }}</span>
                                <span class="idt-fact__value">{{ \App\CentralLogics\Helpers::date_format($campaign->created_at) }}</span>
                            </div>
                            <div class="idt-fact">
                                <span class="idt-fact__label">{{ translate('messages.Last updated') }}</span>
                                <span class="idt-fact__value" title="{{ \App\CentralLogics\Helpers::time_date_format($campaign->updated_at) }}">
                                    {{ $campaign->updated_at?->diffForHumans() }}
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header py-2 border-0">
                <div class="search--button-wrapper">
                    @include('partials._table-head', [
                        'title' => translate('messages.Orders'),
                        'count' => $orders->total(),
                    ])
                </div>
            </div>

            @if($orders->total() === 0)
                <div class="cmv-empty">
                    <img src="{{ asset('public/assets/admin/img/empty.png') }}" alt="">
                    <h5>{{ translate('No orders yet') }}</h5>
                </div>
            @else
                <div class="table-responsive datatable-custom">
                    <table class="table table-borderless table-thead-bordered table-nowrap table-align-middle card-table">
                        <thead class="thead-light">
                        <tr>
                            <th>{{ translate('messages.Order') }}</th>
                            <th>{{ translate('messages.Date') }}</th>
                            <th>{{ translate('messages.Customer') }}</th>
                            <th>{{ $store_label }}</th>
                            <th>{{ translate('Payment status') }}</th>
                            <th class="col--numeric">{{ translate('messages.Total') }}</th>
                            <th>{{ translate('Order status') }}</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach($orders as $detail)
                            @php($order = $detail->order)
                            @php($delivery_address = $order ? (is_array($order->delivery_address) ? $order->delivery_address : json_decode($order->delivery_address, true)) : null)
                            <tr>
                                <td>
                                    @if($order)
                                        <a class="font-semibold" href="{{ route('admin.order.details', ['id' => $order->id]) }}">#{{ $order->id }}</a>
                                    @else
                                        <span class="text-muted">#{{ $detail->order_id }}</span>
                                    @endif
                                </td>
                                <td>
                                    @if($order)
                                        <span class="d-block">{{ \App\CentralLogics\Helpers::date_format($order->created_at) }}</span>
                                        <span class="d-block fs-12 text-muted text-uppercase">{{ \App\CentralLogics\Helpers::time_format($order->created_at) }}</span>
                                    @endif
                                </td>
                                <td>
                                    @if($order?->customer)
                                        <a class="text-body" href="{{ route('admin.users.customer.view', [$order->user_id]) }}">{{ $order->customer?->f_name.' '.$order->customer?->l_name }}</a>
                                    @elseif(! empty($delivery_address['contact_person_name']))
                                        <span>{{ $delivery_address['contact_person_name'] }}</span>
                                    @else
                                        <span class="badge badge-soft-danger">{{ translate('messages.Invalid customer data') }}</span>
                                    @endif
                                </td>
                                <td>
                                    @if($order?->store)
                                        <a class="text-body d-inline-block text-truncate max-w-200px" href="{{ route('admin.store.view', [$order->store?->id]) }}" title="{{ $order->store?->name }}">{{ $order->store?->name }}</a>
                                    @else
                                        <span class="text-muted">{{ translate('messages.Store deleted') }}</span>
                                    @endif
                                </td>
                                <td>
                                    @if($order)
                                        <span class="badge {{ $payment_status_badges[$order->payment_status] ?? 'badge-soft-danger' }}">
                                            {{ $payment_status_labels[$order->payment_status] ?? translate('messages.unpaid') }}
                                        </span>
                                    @endif
                                </td>
                                <td class="col--numeric">{{ $order ? \App\CentralLogics\Helpers::format_currency($order->order_amount) : '' }}</td>
                                <td>
                                    @if($order)
                                        <span class="badge {{ $order_status_badges[$order->order_status] ?? 'badge-soft-secondary' }}">
                                            {{ $order_status_labels[$order->order_status] ?? ucfirst(str_replace('_', ' ', $order->order_status)) }}
                                        </span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                @if(count($orders) !== 0)
                    <hr>
                @endif
                <div class="page-area">
                    {!! $orders->withQueryString()->links() !!}
                </div>
            @endif
        </div>
    </div>
@endsection

@push('script_2')
    <script>
        "use strict";

        const DESC_MORE = '{{ translate('See more') }}';
        const DESC_LESS = '{{ translate('See less') }}';

        function syncDescriptionToggles() {
            document.querySelectorAll('.idt-hero__desc').forEach(function (desc) {
                const toggle = desc.nextElementSibling;
                if (! toggle || ! toggle.classList.contains('idt-hero__desc-toggle')) return;
                if (desc.offsetParent === null || ! desc.classList.contains('idt-hero__desc--clamped')) return;
                toggle.classList.toggle('is-visible', desc.scrollHeight > desc.clientHeight + 1);
            });
        }

        $(document).on('click', '.idt-hero__desc-toggle', function () {
            const clamped = this.previousElementSibling.classList.toggle('idt-hero__desc--clamped');
            this.textContent = clamped ? DESC_MORE : DESC_LESS;
        });

        $(window).on('load resize', syncDescriptionToggles);
        $(syncDescriptionToggles);
    </script>
@endpush
