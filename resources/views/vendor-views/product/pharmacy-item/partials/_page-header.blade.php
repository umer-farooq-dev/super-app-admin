<div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div>
        <h1 class="page-header-title">
            <span class="page-header-icon"><img src="{{ asset('public/assets/admin/img/items.png') }}" alt=""></span>
            <span>{{ $title }}</span>
        </h1>
        <p class="text-muted font-size-sm mb-0 mt-1">{{ $subtitle }}</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        @if (\App\Support\Vendor\StoreContext::store()?->item_section)
            <a href="{{ route('vendor.item.product_gallery') }}" class="btn btn--primary-light">{{ translate('Item Gallery') }}</a>
        @endif
        <a href="{{ route('vendor.item.pending_item_list') }}" class="btn btn--primary-light">{{ translate('New Item Request') }}</a>
    </div>
</div>
