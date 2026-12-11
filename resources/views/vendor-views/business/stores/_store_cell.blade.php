<div class="table-rest-info">
    <img class="img--60 rounded onerror-image" alt=""
         data-onerror-image="{{ asset('public/assets/admin/img/160x160/img1.jpg') }}"
         src="{{ $store->logo_full_url ?? asset('public/assets/admin/img/160x160/img1.jpg') }}">
    <div class="info">
        <div class="store-name-row">
            <a class="text--title" href="{{ route('vendor.business.stores.show', $store->id) }}">{{ $rows[$store->id]['name'] }}</a>
            @include('partials._verified_store_badge', ['store' => $store])
        </div>
        <div class="font-light">{{ $store->module?->module_name }}</div>
    </div>
</div>
