@extends('layouts.admin.app')

@section('title', translate('Deliveryman preview'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/view-pages/item-reviews.css') }}">
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/view-pages/delivery-man-preview.css') }}?v={{ @filemtime(public_path('assets/admin/css/view-pages/delivery-man-preview.css')) }}">
@endpush

@section('content')
    @php
        $is_approved = $deliveryMan->application_status === 'approved';
        $full_name = trim($deliveryMan->f_name . ' ' . $deliveryMan->l_name);
        $state = ! $is_approved
            ? $deliveryMan->application_status
            : (! $deliveryMan->status ? 'suspended' : ($deliveryMan->active ? 'online' : 'offline'));
        $state_chips = [
            'online' => ['dmp-chip--ok', translate('messages.online')],
            'offline' => ['', translate('messages.offline')],
            'suspended' => ['dmp-chip--danger', translate('messages.suspended')],
            'pending' => ['dmp-chip--info', translate('messages.pending')],
            'denied' => ['dmp-chip--danger', translate('messages.denied')],
        ];
        $review_count = $deliveryMan->reviews->count();
        $rating_counts = $deliveryMan->reviews->countBy('rating');
        $average_rating = count($deliveryMan->rating) > 0 ? (float) $deliveryMan->rating[0]->average : 0;
        $wallet = $deliveryMan->wallet;
        $balance = $wallet ? $wallet->total_earning - ($wallet->total_withdrawn + $wallet->pending_withdraw + $wallet->collected_cash) : 0;
        $export_query = request()->query();
    @endphp

    <div class="content container-fluid pb-0">
        @include('admin-views.delivery-man.partials._page_header')
    </div>

    <div class="content container-fluid pt-0 dmp rvw">
        <div class="card dmp-card">
            @if ($is_approved)
                <div class="dmp-card__head">
                    <h2 class="dmp-card__title">{{ translate('Deliveryman details') }}</h2>
                    <div class="dmp-actions">
                        <a href="javascript:"
                           class="btn request-alert {{ $deliveryMan->status ? 'btn--danger' : 'btn--primary' }}"
                           data-url="{{ route('admin.users.delivery-man.status', [$deliveryMan->id, $deliveryMan->status ? 0 : 1]) }}"
                           data-message="{{ $deliveryMan->status ? translate('messages.You want to suspend this deliveryman') : translate('messages.You want to unsuspend this deliveryman') }}">
                            <i class="{{ $deliveryMan->status ? 'tio-block' : 'tio-checkmark-circle-outlined' }}"></i>
                            {{ $deliveryMan->status ? translate('Suspend this deliveryman') : translate('Unsuspend this deliveryman') }}
                        </a>
                        <div class="dropdown">
                            <button class="btn btn--primary dropdown-toggle" type="button" id="dmEditMenu"
                                    data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                                <i class="tio-edit"></i> {{ translate('Edit') }}
                            </button>
                            <div class="dropdown-menu dropdown-menu-right" aria-labelledby="dmEditMenu">
                                <a class="dropdown-item" href="{{ route('admin.users.delivery-man.edit', [$deliveryMan->id]) }}">
                                    <i class="tio-user-outlined mr-2"></i>{{ translate('messages.Edit information') }}
                                </a>
                                <a class="dropdown-item" data-toggle="modal" data-target="#work_switcher" href="javascript:">
                                    <i class="tio-sync mr-2"></i>{{ translate('Edit delivery type') }}
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            @endif

            <div class="dmp-profile {{ $is_approved ? '' : 'dmp-profile--solo' }}">
                <div class="dmp-profile__main">
                    <div class="dmp-avatar">
                        <img class="onerror-image" src="{{ $deliveryMan->image_full_url }}"
                             data-onerror-image="{{ asset('public/assets/admin/img/160x160/img1.jpg') }}" alt="{{ $full_name }}">
                        @if ($is_approved)
                            <span class="dmp-avatar__dot dmp-avatar__dot--{{ $state }}" aria-hidden="true"></span>
                        @endif
                    </div>

                    <div class="dmp-profile__body">
                        <h3 class="dmp-name" title="{{ $full_name }}">{{ $full_name }}</h3>
                        <div class="dmp-chips">
                            @if (isset($state_chips[$state]))
                                <span class="dmp-chip {{ $state_chips[$state][0] }}">{{ $state_chips[$state][1] }}</span>
                            @endif
                            <span class="dmp-chip dmp-chip--accent">
                                {{ $deliveryMan->earning ? translate('Freelancer') : translate('Salary based') }}
                            </span>
                            <span class="dmp-chip">#{{ $deliveryMan->id }}</span>
                        </div>

                        <div class="dmp-contact">
                            @if ($deliveryMan->email)
                                <a href="mailto:{{ $deliveryMan->email }}"><i class="tio-email-outlined"></i>{{ $deliveryMan->email }}</a>
                            @endif
                            @if ($deliveryMan->phone)
                                <a href="tel:{{ $deliveryMan->phone }}"><i class="tio-call-talking-quiet"></i>{{ $deliveryMan->phone }}</a>
                            @endif
                        </div>

                        <div class="dmp-meta">
                            <div class="dmp-meta__item">
                                <span class="dmp-meta__label"><i class="tio-car"></i> {{ translate('messages.Vehicle type') }}</span>
                                <span class="dmp-meta__value">{{ $deliveryMan->vehicle?->type ?? translate('messages.Unknown Vehicle') }}</span>
                            </div>
                            <div class="dmp-meta__item">
                                <span class="dmp-meta__label"><i class="tio-poi-outlined"></i> {{ translate('messages.Zone') }}</span>
                                <span class="dmp-meta__value">{{ $deliveryMan->zone?->name ?? translate('Zone deleted') }}</span>
                            </div>
                            <div class="dmp-meta__item">
                                <span class="dmp-meta__label"><i class="tio-calendar"></i> {{ translate('Joined') }}</span>
                                <span class="dmp-meta__value">{{ \App\CentralLogics\Helpers::date_format($deliveryMan->created_at) }}</span>
                            </div>
                        </div>
                    </div>
                </div>

                @if ($is_approved)
                    <div class="dmp-profile__rating">
                        @if ($review_count > 0)
                            <div class="dmp-score">
                                <span>
                                    <span class="dmp-score__value">{{ number_format($average_rating, 1) }}</span>
                                    <span class="dmp-score__scale">/5</span>
                                </span>
                                @include('admin-views.product.partials._rating-stars', ['rating' => $average_rating])
                                <span class="dmp-score__meta">{{ translate('messages.Reviews') }}: {{ $review_count }}</span>
                            </div>
                            <ul class="rvw-bars">
                                @foreach ([5, 4, 3, 2, 1] as $star)
                                    @php($star_count = (int) ($rating_counts[$star] ?? 0))
                                    <li>
                                        <span class="rvw-bar">
                                            <span class="rvw-bar__label">{{ $star }} <i class="tio-star"></i></span>
                                            <span class="rvw-bar__track">
                                                <span class="rvw-bar__fill" style="inline-size: {{ round($star_count * 100 / $review_count) }}%"></span>
                                            </span>
                                            <span class="rvw-bar__count">{{ $star_count }}</span>
                                        </span>
                                    </li>
                                @endforeach
                            </ul>
                        @else
                            <div class="dmp-no-rating">
                                <img src="{{ asset('public/assets/admin/img/icons/no_rating.png') }}" alt="">
                                <span>{{ translate('messages.No review/rating given yet') }}</span>
                            </div>
                        @endif
                    </div>
                @endif
            </div>
        </div>

        @if ($is_approved)
            <div class="mdb-kpis mdb-kpis--fluid mt-3">
                <div class="mdb-kpi mdb-tone--blue">
                    <span class="mdb-kpi__top"><span class="mdb-kpi__icon"><i class="tio-shopping-basket-outlined"></i></span></span>
                    <span class="mdb-kpi__label">{{ translate('messages.Total delivered orders') }}</span>
                    <span class="mdb-kpi__value">{{ number_format(count($deliveryMan->order_transaction)) }}</span>
                </div>
                <div class="mdb-kpi mdb-tone--amber">
                    <span class="mdb-kpi__top"><span class="mdb-kpi__icon"><i class="tio-money"></i></span></span>
                    <span class="mdb-kpi__label">{{ translate('Cash in hand') }}</span>
                    <span class="mdb-kpi__value">{{ \App\CentralLogics\Helpers::format_currency($wallet?->collected_cash ?? 0) }}</span>
                </div>
                <div class="mdb-kpi mdb-tone--green">
                    <span class="mdb-kpi__top"><span class="mdb-kpi__icon"><i class="tio-wallet-outlined"></i></span></span>
                    <span class="mdb-kpi__label">{{ translate('messages.Total earning') }}</span>
                    <span class="mdb-kpi__value">{{ \App\CentralLogics\Helpers::format_currency($wallet?->total_earning ?? 0) }}</span>
                </div>
                @if ($deliveryMan->earning)
                    @if ($balance > 0)
                        <div class="mdb-kpi mdb-tone--teal">
                            <span class="mdb-kpi__top"><span class="mdb-kpi__icon"><i class="tio-money-vs"></i></span></span>
                            <span class="mdb-kpi__label">{{ translate('Withdrawable balance') }}</span>
                            <span class="mdb-kpi__value">{{ \App\CentralLogics\Helpers::format_currency(abs($balance)) }}</span>
                        </div>
                    @elseif ($balance < 0)
                        <div class="mdb-kpi mdb-tone--red">
                            <span class="mdb-kpi__top"><span class="mdb-kpi__icon"><i class="tio-money-vs"></i></span></span>
                            <span class="mdb-kpi__label">{{ translate('Payable balance') }}</span>
                            <span class="mdb-kpi__value">{{ \App\CentralLogics\Helpers::format_currency(abs($wallet->collected_cash)) }}</span>
                        </div>
                    @else
                        <div class="mdb-kpi mdb-tone--slate">
                            <span class="mdb-kpi__top"><span class="mdb-kpi__icon"><i class="tio-money-vs"></i></span></span>
                            <span class="mdb-kpi__label">{{ translate('messages.balance') }}</span>
                            <span class="mdb-kpi__value">{{ \App\CentralLogics\Helpers::format_currency(0) }}</span>
                        </div>
                    @endif
                    <div class="mdb-kpi mdb-tone--violet">
                        <span class="mdb-kpi__top"><span class="mdb-kpi__icon"><i class="tio-checkmark-circle-outlined"></i></span></span>
                        <span class="mdb-kpi__label">{{ translate('Total withdrawn') }}</span>
                        <span class="mdb-kpi__value">{{ \App\CentralLogics\Helpers::format_currency($wallet?->total_withdrawn ?? 0) }}</span>
                    </div>
                    <div class="mdb-kpi mdb-tone--orange">
                        <span class="mdb-kpi__top"><span class="mdb-kpi__icon"><i class="tio-time"></i></span></span>
                        <span class="mdb-kpi__label">{{ translate('messages.Pending withdraw') }}</span>
                        <span class="mdb-kpi__value">{{ \App\CentralLogics\Helpers::format_currency($wallet?->pending_withdraw ?? 0) }}</span>
                    </div>
                    <div class="mdb-kpi mdb-tone--teal">
                        <span class="mdb-kpi__top"><span class="mdb-kpi__icon"><i class="tio-star-outlined"></i></span></span>
                        <span class="mdb-kpi__label">{{ translate('Loyalty point') }}</span>
                        <span class="mdb-kpi__value">{{ number_format((int) $deliveryMan->loyalty_point) }}</span>
                    </div>
                @endif
            </div>
        @endif

        <div class="card dmp-card mt-3">
            <div class="dmp-card__head">
                <h2 class="dmp-card__title">{{ $is_approved ? translate('Identity documents') : translate('Registration information') }}</h2>
            </div>
            <div class="dmp-card__body">
                <dl class="dmp-facts">
                    @unless ($is_approved)
                        <div class="dmp-fact">
                            <dt>{{ translate('First name') }}</dt>
                            <dd>{{ $deliveryMan->f_name }}</dd>
                        </div>
                        <div class="dmp-fact">
                            <dt>{{ translate('Last name') }}</dt>
                            <dd>{{ $deliveryMan->l_name }}</dd>
                        </div>
                        <div class="dmp-fact">
                            <dt>{{ translate('messages.email') }}</dt>
                            <dd>{{ $deliveryMan->email }}</dd>
                        </div>
                        <div class="dmp-fact">
                            <dt>{{ translate('Phone') }}</dt>
                            <dd>{{ $deliveryMan->phone }}</dd>
                        </div>
                    @endunless
                    <div class="dmp-fact">
                        <dt>{{ translate('Identity type') }}</dt>
                        <dd>{{ identity_type_label($deliveryMan->identity_type) }}</dd>
                    </div>
                    <div class="dmp-fact">
                        <dt>{{ translate('messages.Identification number') }}</dt>
                        <dd>{{ $deliveryMan->identity_number }}</dd>
                    </div>
                </dl>

                @if (count($deliveryMan->identity_image_full_url ?? []))
                    <div class="dmp-docs">
                        @foreach ($deliveryMan->identity_image_full_url as $key => $img)
                            <button type="button" class="dmp-doc" data-toggle="modal" data-target="#image-{{ $key }}"
                                    aria-label="{{ translate('Identity image') }}">
                                <img class="onerror-image" src="{{ $img }}"
                                     data-onerror-image="{{ asset('public/assets/admin/img/900x400/img1.jpg') }}" alt="">
                                <span class="dmp-doc__zoom" aria-hidden="true"><i class="tio-zoom-in"></i></span>
                            </button>
                        @endforeach
                    </div>
                @else
                    <p class="dmp-blank">{{ translate('No data found') }}</p>
                @endif
            </div>
        </div>

        @if ($is_approved)
            <div class="card mt-3">
                <div class="card-header py-2 border-0">
                    <div class="search--button-wrapper">
                        @include('partials._table-head', [
                            'title' => translate('Review list'),
                            'count' => $reviews->total(),
                            'count_id' => 'itemCount',
                        ])

                        <form class="search-form min--260">
                            <div class="input-group input--group">
                                <input id="datatableSearch_" type="search" name="search" class="form-control h--40px"
                                       placeholder="{{ translate('Search') }}" value="{{ request()->search }}"
                                       aria-label="{{ translate('Search') }}">
                                <button type="submit" class="btn btn--secondary"><i class="tio-search"></i></button>
                            </div>
                        </form>

                        <div class="hs-unfold">
                            <a class="js-hs-unfold-invoker btn btn-sm btn-white dropdown-toggle min-height-40" href="javascript:;"
                               data-hs-unfold-options='{"target": "#usersExportDropdown", "type": "css-animation"}'>
                                <i class="tio-download-to mr-1"></i> {{ translate('messages.Export') }}
                            </a>
                            <div id="usersExportDropdown" class="hs-unfold-content dropdown-unfold dropdown-menu dropdown-menu-sm-right">
                                <span class="dropdown-header">{{ translate('messages.Download options') }}</span>
                                <a id="export-excel" class="dropdown-item"
                                   href="{{ route('admin.users.delivery-man.review-export', array_merge($export_query, ['type' => 'excel', 'id' => $deliveryMan->id])) }}">
                                    <img class="avatar avatar-xss avatar-4by3 mr-2" src="{{ asset('public/assets/admin/svg/components/excel.svg') }}" alt="">
                                    Excel
                                </a>
                                <a id="export-csv" class="dropdown-item"
                                   href="{{ route('admin.users.delivery-man.review-export', array_merge($export_query, ['type' => 'csv', 'id' => $deliveryMan->id])) }}">
                                    <img class="avatar avatar-xss avatar-4by3 mr-2" src="{{ asset('public/assets/admin/svg/components/placeholder-csv-format.svg') }}" alt="">
                                    CSV
                                </a>
                            </div>
                        </div>
                    </div>
                </div>

                @if ($reviews->total() === 0)
                    <div class="empty--data">
                        <img src="{{ asset('public/assets/admin/svg/illustrations/sorry.svg') }}" alt="">
                        <h5>{{ translate('No data found') }}</h5>
                    </div>
                @else
                    <div class="table-responsive datatable-custom">
                        <table class="table table-borderless table-thead-bordered table-nowrap table-align-middle card-table">
                            <thead class="thead-light">
                                <tr>
                                    <th>{{ translate('Review ID') }}</th>
                                    <th>{{ translate('messages.Order ID') }}</th>
                                    <th>{{ translate('messages.Customer') }}</th>
                                    <th>{{ translate('messages.Rating') }}</th>
                                    <th>{{ translate('messages.review') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($reviews as $review)
                                    <tr>
                                        <td><span class="text-muted">#{{ $review->id }}</span></td>
                                        <td>
                                            <a class="font-semibold" href="{{ route('admin.order.all-details', ['id' => $review->order_id]) }}">#{{ $review->order_id }}</a>
                                        </td>
                                        <td>
                                            @if ($review->customer)
                                                <a class="media align-items-center text-body" href="{{ route('admin.users.customer.view', [$review->user_id]) }}">
                                                    @include('partials._user-avatar', [
                                                        'imageUrl' => $review->customer->image_full_url,
                                                        'size' => 36,
                                                    ])
                                                    <span class="media-body ml-2 text-truncate max-w-200px">{{ trim($review->customer->f_name . ' ' . $review->customer->l_name) }}</span>
                                                </a>
                                            @else
                                                <span class="text-muted">{{ translate('No data found') }}</span>
                                            @endif
                                        </td>
                                        <td>
                                            <span class="d-inline-flex align-items-center gap-2">
                                                @include('admin-views.product.partials._rating-stars', ['rating' => $review->rating])
                                                <span class="font-semibold">{{ $review->rating }}</span>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="dmp-review__comment" title="{{ $review->comment }}">{{ $review->comment }}</span>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <hr>
                    <div class="page-area">
                        {!! $reviews->withQueryString()->links() !!}
                    </div>
                @endif
            </div>
        @endif
    </div>

    @foreach ($deliveryMan->identity_image_full_url ?? [] as $key => $img)
        <div class="modal fade" id="image-{{ $key }}" tabindex="-1" role="dialog" aria-labelledby="image-{{ $key }}-title" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-lg">
                <div class="modal-content">
                    <div class="modal-header modal-header--pro">
                        <span class="modal-header__icon" aria-hidden="true"><i class="tio-user-big-outlined"></i></span>
                        <h4 class="modal-title" id="image-{{ $key }}-title">{{ translate('Identity image') }}</h4>
                        <button type="button" class="close modal-header__close" data-dismiss="modal">
                            <span class="tio-clear" aria-hidden="true"></span><span class="sr-only">{{ translate('messages.Close') }}</span>
                        </button>
                    </div>
                    <div class="modal-body">
                        <img class="w-100 rounded onerror-image" src="{{ $img }}"
                             data-onerror-image="{{ asset('public/assets/admin/img/900x400/img1.jpg') }}" alt="">
                    </div>
                </div>
            </div>
        </div>
    @endforeach

    <div class="modal fade" id="work_switcher">
        <div class="modal-dialog modal-dialog-centered max-w-500px">
            <div class="modal-content">
                <div class="modal-header pr-3">
                    <button type="button" class="close border bg-modal-btn rounded-circle" data-dismiss="modal">
                        <span aria-hidden="true" class="tio-clear text-light-gray"></span>
                    </button>
                </div>
                <div class="modal-body px-sm-4 px-3 pb-5 pt-0 text-center">
                    <img width="80" class="mb-3" src="{{ asset('public/assets/admin/img/icons/deliveryman-type.png') }}" alt="">
                    <h3 class="font-weight-normal text-dark mb-4">
                        {{ translate('This deliveryman is currently on') }}<br>
                        <strong>{{ $deliveryMan->earning ? translate('Freelancer') : translate('Salary based') }}</strong>
                    </h3>
                    <div class="bg-light2 rounded p-sm-4 p-3">
                        <p class="fs-14 mb-20 text-body">{{ translate('Do you want to change the delivery type?') }}</p>
                        <div class="btn--container justify-content-center">
                            <button type="button" class="btn btn--reset min-w-120" data-dismiss="modal">{{ translate('messages.Cancel') }}</button>
                            <a href="{{ route('admin.users.delivery-man.earning', ['id' => $deliveryMan->id, 'status' => $deliveryMan->earning ? 0 : 1]) }}"
                               class="btn btn--primary min-w-120">
                                <i class="tio-sync"></i> {{ $deliveryMan->earning ? translate('Switch to salary based') : translate('Switch to freelancer') }}
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('script_2')
    <script>
        "use strict";
        $(document).on('click', '.request-alert', function () {
            const url = $(this).data('url');
            Swal.fire({
                title: '{{ translate('messages.Are you sure?') }}',
                text: $(this).data('message'),
                type: 'warning',
                showCancelButton: true,
                cancelButtonColor: 'default',
                confirmButtonColor: '#FC6A57',
                cancelButtonText: '{{ translate('messages.No') }}',
                confirmButtonText: '{{ translate('messages.Yes') }}',
                reverseButtons: true
            }).then((result) => {
                if (result.value) {
                    location.href = url;
                }
            });
        });
    </script>
@endpush
