@include('partials._dashboard-list-card', [
    'title' => Config::get('module.current_module_type') == 'food' ? translate('Most rated food') : translate('Most rated items'),
    'icon' => 'tio-star-outlined',
    'tone' => 'amber',
    'view_all_url' => route('admin.item.list'),
    'placeholder' => asset('public/assets/admin/img/100x100/2.png'),
    'metric_icon' => 'tio-star',
    'metric_label' => translate('Ratings'),
    'rows' => collect($top_rated_foods)->map(fn ($item) => [
        'url' => route('admin.item.view', [$item->id]),
        'image' => $item->image_full_url,
        'name' => $item->name ?? translate('Item deleted'),
        'metric' => $item->rating_count,
    ]),
])
