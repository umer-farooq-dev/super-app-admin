@include('partials._dashboard-list-card', [
    'title' => Config::get('module.current_module_type') == 'food' ? translate('Most popular restaurants') : translate('Most popular stores'),
    'icon' => 'tio-heart-outlined',
    'tone' => 'red',
    'view_all_url' => route('admin.store.list'),
    'placeholder' => asset('public/assets/admin/img/100x100/1.png'),
    'metric_icon' => 'tio-heart',
    'metric_label' => translate('Wishlisted'),
    'rows' => collect($popular)->map(fn ($row) => [
        'url' => route('admin.store.view', $row->store_id),
        'image' => $row->store?->logo_full_url,
        'name' => $row->store?->name ?? translate('Store deleted'),
        'metric' => $row->count,
    ]),
])
