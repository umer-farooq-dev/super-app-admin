@extends('layouts.admin.app')

@section('title', translate('Item Preview'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/view-pages/item-detail.css') }}">
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/view-pages/pharmacy-item.css') }}?v={{ @filemtime(public_path('assets/admin/css/view-pages/pharmacy-item.css')) }}">
@endpush

@section('content')
    <div class="content container-fluid idt">
        <div class="page-header">
            <div class="row align-items-center g-2">
                <div class="col-xl col-12">
                    <h1 class="page-header-title text-break">
                        <span class="page-header-icon">
                            <img src="{{ asset('public/assets/admin/img/items.png') }}" alt="">
                        </span>
                        <span>{{ $item->name }}</span>
                    </h1>
                    <p class="text-muted font-size-sm mb-0 mt-1">{{ translate('messages.Everything about this item, from its price and stock to how it has sold.') }}</p>
                </div>
                <div class="col-xl-auto col-12">
                    <div class="idt-actions">
                        <button type="button" class="btn idt-btn--danger pharmacy-item-delete-btn" data-id="pharmacy-item-delete-{{ $item->id }}">
                            <i class="tio-delete-outlined"></i> {{ translate('messages.Delete') }}
                        </button>
                        <form action="{{ route('admin.item.delete', [$item->id]) }}" method="post" id="pharmacy-item-delete-{{ $item->id }}">
                            @csrf @method('delete')
                            <input type="hidden" name="from_detail" value="1">
                        </form>
                        <div class="idt-switch">
                            <span class="idt-switch__label">{{ translate('messages.Status') }}</span>
                            <label class="toggle-switch toggle-switch-sm" for="pharmacy-item-status-{{ $item->id }}">
                                <input type="checkbox" class="toggle-switch-input redirect-url" data-ajax="true"
                                    id="pharmacy-item-status-{{ $item->id }}"
                                    data-url="{{ route('admin.item.status', [$item->id, $item->status ? 0 : 1]) }}"
                                    {{ $item->status ? 'checked' : '' }}>
                                <span class="toggle-switch-label"><span class="toggle-switch-indicator"></span></span>
                            </label>
                        </div>
                        <a href="{{ route('admin.item.edit', [$item->id]) }}" class="btn btn--primary">
                            <i class="tio-edit"></i> {{ translate('messages.Edit Item') }}
                        </a>
                    </div>
                </div>
            </div>
        </div>

        @include('admin-views.product.pharmacy-item.partials._view-overview')
        @include('admin-views.product.pharmacy-item.partials._view-information')
        @include('admin-views.product.pharmacy-item.partials._view-alternatives')
        @include('admin-views.product.pharmacy-item.partials._store-list')
    </div>

    @include('admin-views.product.pharmacy-item.partials._delete-modal', ['followRedirect' => true])
    @include('admin-views.product.pharmacy-item.partials._store-delete-modal')

    <div id="pharmacy-store-drawer" class="custom-offcanvas d-flex flex-column justify-content-between">
        <div id="pharmacy-store-drawer-body" class="h-100"></div>
    </div>
    <div id="offcanvasOverlay" class="offcanvas-overlay"></div>
@endsection

@push('script_2')
    <script src="{{ asset('public/assets/admin/js/view-pages/pharmacy-item-list.js') }}?v={{ @filemtime(public_path('assets/admin/js/view-pages/pharmacy-item-list.js')) }}"></script>
@endpush
