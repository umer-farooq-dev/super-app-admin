@include('partials._dashboard-list-card', [
    'title' => translate('Top rated stores'),
    'icon' => 'tio-star-outlined',
    'tone' => 'amber',
    'view_all_url' => route('admin.store.list'),
    'placeholder' => asset('public/assets/admin/img/100x100/1.png'),
    'metric_icon' => 'tio-star',
    'metric_label' => translate('Rating'),
    'rows' => collect($top_rated_stores)->map(fn ($store) => [
        'url' => route('admin.store.view', $store->id),
        'image' => $store->logo_full_url,
        'name' => $store->name,
        'metric' => $store->avg_rating_all,
        'metric_text' => number_format((float) $store->avg_rating_all, 1),
    ]),
])
