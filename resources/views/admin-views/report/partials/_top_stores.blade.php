@include('admin-views.report.partials._earning-rank-list', [
    'title' => translate('Top earning from stores'),
    'icon' => 'tio-shop-outlined',
    'tone' => 'amber',
    'placeholder' => asset('public/assets/admin/img/100x100/1.png'),
    'rows' => $topStores->map(fn ($store) => [
        'url' => route('admin.store.view', $store->id),
        'image' => \App\CentralLogics\Helpers::get_full_url('store', $store->logo, $store->storage),
        'name' => $store->store_name,
        'sub' => $store->zone_name . ' · ' . translate('Orders') . ': ' . number_format($store->total_transactions),
        'amount' => $store->total_earning,
    ]),
])
