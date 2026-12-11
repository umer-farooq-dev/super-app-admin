@extends('layouts.admin.app')

@section('title', translate('Item List'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/view-pages/item-list.css') }}">
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
@endpush

@section('content')
    <div class="content container-fluid">
        <div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <h1 class="page-header-title">
                    <span class="page-header-icon">
                        <img src="{{ asset('public/assets/admin/img/items.png') }}" alt="">
                    </span>
                    <span>{{ translate('Item List') }}</span>
                </h1>
                <p class="text-muted font-size-sm mb-0 mt-1">
                    {{ translate('messages.Everything on sale in this module, with the store and price of each.') }}
                </p>
            </div>
            <a href="{{ route('admin.item.approval_list') }}" class="btn btn--primary-light">
                {{ translate('New Item Request') }}
            </a>
        </div>

        @include('admin-views.product.pharmacy-item.partials._list')
    </div>

    @include('admin-views.product.pharmacy-item.partials._delete-modal')
    @include('admin-views.product.pharmacy-item.partials._filter-drawer')
@endsection

@push('script_2')
    <script src="{{ asset('public/assets/admin/js/view-pages/pharmacy-item-list.js') }}?v={{ @filemtime(public_path('assets/admin/js/view-pages/pharmacy-item-list.js')) }}"></script>
@endpush
