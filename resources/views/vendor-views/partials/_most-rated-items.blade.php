{{-- The store dashboard's rail, as item cards (the Business overview's design). --}}
@include('partials._dashboard-item-cards', [
    'title' => translate('Top rated items'),
    'icon' => 'tio-star-outlined',
    'tone' => 'amber',
    'view_all_url' => route('vendor.item.list'),
    'placeholder' => asset('public/assets/admin/img/100x100/2.png'),
    'metric_icon' => 'tio-star',
    'metric_label' => translate('Ratings'),
    'empty_icon' => 'tio-star-outlined',
    'empty_text' => translate('No top rated items yet'),
    'empty_sub' => translate('Items will appear here once customers leave reviews'),
    'rows' => collect($most_rated_items)->map(fn ($item) => [
        'url' => route('vendor.item.view', [$item->id]),
        'image' => $item->image_full_url,
        'name' => $item->name ?? translate('Item deleted'),
        'sub' => translate('Reviews') . ': ' . number_format($item->rating_count),
        'metric' => $item->avg_rating,
        'metric_text' => number_format((float) $item->avg_rating, 1),
    ]),
])
