{{--
    The pharmacy request preview.

    Pharmacy approves items in place -- there is no TempProduct -- so this is the same Item that
    `view()` renders, laid out as a decision rather than as a catalogue entry: the same two
    partials on the left, the decision and who sent it on the right. The structure matches
    `admin-views/product/requested_product_view.blade.php`, which is what every other module shows
    for a request, so the two pages read the same way.
--}}
@extends('layouts.admin.app')

@section('title', translate('Item Preview'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/view-pages/item-detail.css') }}?v={{ @filemtime(public_path('assets/admin/css/view-pages/item-detail.css')) }}">
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/view-pages/pharmacy-item.css') }}?v={{ @filemtime(public_path('assets/admin/css/view-pages/pharmacy-item.css')) }}">
@endpush

@section('content')
    @php($rejected = (bool) $item->pharmacy_item_details?->is_rejected)
    @php($requester = $item->requesterPharmacyStoreItem?->store)

    <div class="content container-fluid idt">
        <div class="page-header">
            <div class="row align-items-center g-2">
                <div class="col-md-8 col-12">
                    <h1 class="page-header-title text-break">
                        <span class="page-header-icon">
                            <img src="{{ asset('public/assets/admin/img/outline/package.svg') }}" alt="">
                        </span>
                        <span>{{ $item->name }}</span>
                    </h1>
                    <div class="idt-pills">
                        @if($rejected)
                            <span class="idt-pill idt-pill--danger">
                                <i class="tio-remove-circle-outlined"></i> {{ translate('messages.rejected') }}
                            </span>
                        @else
                            <span class="idt-pill idt-pill--wait">
                                <i class="tio-hourglass-outlined"></i> {{ translate('messages.Awaiting decision') }}
                            </span>
                        @endif

                        {{-- Always a new item: pharmacy has no edit-a-live-item request. --}}
                        <span class="idt-pill">
                            <i class="tio-add-circle"></i> {{ translate('messages.New item') }}
                        </span>

                        <span class="idt-pill idt-pill--muted">#{{ $item->id }}</span>
                        <span class="idt-pill idt-pill--muted">
                            <i class="tio-time"></i>
                            {{ translate('messages.Submitted') }} {{ $item->updated_at?->diffForHumans() }}
                        </span>
                    </div>
                </div>
                <div class="col-md-4 col-12">
                    <div class="idt-actions">
                        <a class="btn btn--reset" href="{{ route('admin.item.approval_list', ['module_id' => request('module_id')]) }}">
                            <i class="tio-arrow-backward"></i> {{ translate('messages.Back to requests') }}
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-2">
            <div class="col-lg-8 col-12 d-flex flex-column">
                <div class="idt-equal">
                    @include('admin-views.product.pharmacy-item.partials._view-overview')
                </div>
            </div>

            <div class="col-lg-4 col-12 d-flex flex-column">
                <div class="idt-equal">
                    <div class="card idt-decide">
                        <div class="card-body">
                            <h2 class="idt-card__title">{{ translate('messages.Your decision') }}</h2>
                            <p class="idt-decide__hint">
                                {{ translate('messages.Approving publishes this item to the storefront.') }}
                            </p>

                            @if($requester)
                                <a class="idt-store" href="{{ route('admin.store.view', [$requester->id]) }}">
                                    <img class="idt-store__logo onerror-image"
                                         src="{{ $requester->logo_full_url }}"
                                         data-onerror-image="{{ asset('public/assets/admin/img/160x160/img1.jpg') }}"
                                         alt="{{ $requester->name }}">
                                    <span class="idt-store__body">
                                        <span class="idt-store__name">{{ $requester->name }}</span>
                                        @if($requester->zone)
                                            <span class="idt-store__meta">
                                                <i class="tio-poi-outlined"></i> {{ $requester->zone->name }}
                                            </span>
                                        @endif
                                    </span>
                                </a>
                            @endif

                            @if ($rejected && $item->pharmacy_item_details?->note)
                                <div class="idt-note">
                                    <span class="idt-note__label">{{ translate('messages.Reason given') }}</span>
                                    <p>{{ $item->pharmacy_item_details->note }}</p>
                                </div>
                            @endif

                            <div class="idt-decide__actions">
                                <a class="btn btn--primary" href="javascript:"
                                    data-ajax-action="{{ route('admin.item.approved', ['id' => $item->id]) }}"
                                    data-ajax-method="get"
                                    data-ajax-confirm="{{ translate('messages.You want to approve this product') }}"
                                    data-ajax-confirm-yes="{{ translate('Approve') }}"
                                    data-ajax-reload="true">
                                    <i class="tio-checkmark-circle-outlined"></i> {{ translate('Approve') }}
                                </a>

                                @unless ($rejected)
                                    <a class="btn btn--danger pharmacy-item-deny-btn" href="javascript:" data-id="{{ $item->id }}">
                                        <i class="tio-clear-circle-outlined"></i> {{ translate('messages.Reject') }}
                                    </a>
                                @endunless

                                <a class="btn btn-outline-primary" href="{{ route('admin.item.edit', [$item->id]) }}">
                                    <i class="tio-edit"></i> {{ translate('Edit & approve') }}
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        @include('admin-views.product.pharmacy-item.partials._item-specs')
        @include('admin-views.product.pharmacy-item.partials._view-description')
        @include('admin-views.product.pharmacy-item.partials._view-alternatives')
        @include('admin-views.product.pharmacy-item.partials._store-list')
    </div>

    @include('admin-views.product.pharmacy-item.partials._deny-modal', [
        'denyRedirect' => route('admin.item.approval_list', ['approval' => 'rejected']),
    ])
    @include('admin-views.product.pharmacy-item.partials._store-delete-modal')

    <div id="pharmacy-store-drawer" class="custom-offcanvas d-flex flex-column justify-content-between">
        <div id="pharmacy-store-drawer-body" class="h-100"></div>
    </div>
    <div id="offcanvasOverlay" class="offcanvas-overlay"></div>
@endsection

@push('script_2')
    <script src="{{ asset('public/assets/admin/js/view-pages/pharmacy-item-list.js') }}?v={{ @filemtime(public_path('assets/admin/js/view-pages/pharmacy-item-list.js')) }}"></script>
@endpush
