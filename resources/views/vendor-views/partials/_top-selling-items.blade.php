{{-- The store dashboard's rail, as item cards (the Business overview's design). --}}
@include(($ranked ?? false) ? 'partials._dashboard-list-card' : 'partials._dashboard-item-cards', [
    'title' => translate('Top selling items'),
    'icon' => 'tio-shopping-basket-outlined',
    'tone' => 'teal',
    'view_all_url' => route('vendor.item.list'),
    'placeholder' => asset('public/assets/admin/img/placeholder-2.png'),
    'metric_icon' => 'tio-shopping-cart',
    'metric_label' => translate('sold'),
    'empty_icon' => 'tio-shopping-cart-outlined',
    'empty_text' => translate('No top selling items yet'),
    'empty_sub' => translate('Items will appear here once customers start ordering'),
    'rows' => collect($top_sell)->map(fn ($item) => [
        'url' => route('vendor.item.view', [$item->id]),
        'image' => $item->image_full_url,
        'name' => $item->name,
        'metric' => $item->order_count,
    ]),
])
