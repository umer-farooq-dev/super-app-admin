@include('partials._dashboard-list-card', [
    'title' => translate('Top deliveryman'),
    'icon' => 'tio-bike',
    'tone' => 'blue',
    'round' => true,
    'view_all_url' => route('admin.users.delivery-man.list'),
    'placeholder' => asset('public/assets/admin/img/admin.png'),
    'metric_icon' => 'tio-receipt-outlined',
    'metric_label' => translate('Orders'),
    'rows' => collect($top_deliveryman)->map(fn ($deliveryman) => [
        'url' => route('admin.users.delivery-man.preview', [$deliveryman->id]),
        'image' => $deliveryman->image_full_url,
        'name' => $deliveryman->f_name,
        'sub' => $deliveryman->phone,
        'metric' => $deliveryman->orders_count,
    ]),
])
