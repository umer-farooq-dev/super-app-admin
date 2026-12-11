@include('partials._dashboard-list-card', [
    'title' => Config::get('module.current_module_type') == 'food' ? translate('Top selling food') : translate('Top selling items'),
    'icon' => 'tio-shopping-basket-outlined',
    'tone' => 'teal',
    'view_all_url' => route('admin.item.list'),
    'placeholder' => asset('public/assets/admin/img/placeholder-2.png'),
    'metric_icon' => 'tio-shopping-cart',
    'metric_label' => translate('sold'),
    'rows' => collect($top_sell)->map(fn ($item) => [
        'url' => route('admin.item.view', [$item->id]),
        'image' => $item->image_full_url,
        'name' => $item->name,
        'metric' => $item->order_count,
    ]),
])
