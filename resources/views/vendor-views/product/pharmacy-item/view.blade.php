@extends('layouts.vendor.app')

@section('title', translate('Item Preview'))

@include('vendor-views.product.pharmacy-item.partials._page-assets')

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/view-pages/item-detail.css') }}">
@endpush

@section('content')
    <div class="content container-fluid idt">
        <div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <h1 class="page-header-title text-break">
                    <span class="page-header-icon"><img src="{{ asset('public/assets/admin/img/items.png') }}" alt=""></span>
                    <span>{{ $item->name }}</span>
                </h1>
                <p class="text-muted font-size-sm mb-0 mt-1">{{ translate('messages.Everything about this item, from its price and stock to how it has sold.') }}</p>
            </div>
            <button type="button" class="btn btn--primary pharmacy-store-drawer-open" data-url="{{ route('vendor.pharmacy-item.store-item.edit', [$storeItem->id]) }}">
                <i class="tio-edit"></i> {{ translate('Edit My Price & Stock') }}
            </button>
        </div>

        <div class="card mb-3">
            <div class="card-header bg-light border-0">
                <h5 class="card-title mb-0">{{ translate('My Store Pricing') }}</h5>
            </div>
            <div class="card-body">
                <div class="row g-3">
                    @foreach ([
                        translate('Selling Price') => \App\CentralLogics\Helpers::format_currency($storeItem->price),
                        translate('messages.Discount') => $storeItem->discount_type === 'percent' ? (float) $storeItem->discount.'%' : \App\CentralLogics\Helpers::format_currency($storeItem->discount),
                        translate('messages.Stock') => $storeItem->stock,
                        translate('Max. Purchase Limit (Qty)') => $storeItem->maximum_cart_quantity ?? translate('N/A'),
                        translate('messages.Status') => $storeItem->status ? translate('messages.Active') : translate('messages.Inactive'),
                    ] as $label => $value)
                        <div class="col-6 col-md">
                            <span class="d-block text-muted font-size-sm">{{ $label }}</span>
                            <span class="d-block text-title font-weight-bold">{{ $value }}</span>
                        </div>
                    @endforeach
                </div>
                @foreach ($storeItem->variations ?? [] as $variation)
                    <span class="badge badge-soft-dark mt-3 mr-1">{{ $variation['type'] }} : {{ \App\CentralLogics\Helpers::format_currency($variation['price']) }} · {{ translate('messages.Stock') }} {{ $variation['stock'] }}</span>
                @endforeach
            </div>
        </div>

        @include('admin-views.product.pharmacy-item.partials._view-overview')
        @include('admin-views.product.pharmacy-item.partials._view-information')
        @include('admin-views.product.pharmacy-item.partials._view-alternatives', ['linkAlternatives' => false])
    </div>

    @include('vendor-views.product.pharmacy-item.partials._store-drawer-shell')
@endsection
