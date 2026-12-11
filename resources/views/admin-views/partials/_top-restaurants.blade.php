@include('partials._dashboard-list-card', [
    'title' => translate('Top selling stores'),
    'icon' => 'tio-shop-outlined',
    'tone' => 'amber',
    'view_all_url' => route('admin.store.list'),
    'placeholder' => asset('public/assets/admin/img/100x100/1.png'),
    'metric_icon' => 'tio-receipt-outlined',
    'metric_label' => translate('Total orders'),
    'rows' => collect($top_restaurants)->map(fn ($store) => [
        'url' => route('admin.store.view', $store->id),
        'image' => $store->logo_full_url,
        'name' => $store->name,
        'metric' => $store->order_count,
    ]),
])
