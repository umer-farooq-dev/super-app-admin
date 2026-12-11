@include('partials._dashboard-list-card', [
    'title' => translate('Top customers'),
    'icon' => 'tio-crown',
    'tone' => 'violet',
    'round' => true,
    'view_all_url' => route('admin.users.customer.list'),
    'placeholder' => asset('public/assets/admin/img/160x160/img1.jpg'),
    'metric_icon' => 'tio-receipt-outlined',
    'metric_label' => translate('Orders'),
    'rows' => collect($top_customers)->map(fn ($customer) => [
        'url' => route('admin.users.customer.view', [$customer->id]),
        'image' => $customer->image_full_url,
        'name' => $customer->f_name,
        'sub' => $customer->phone,
        'metric' => $customer->order_count,
    ]),
])
