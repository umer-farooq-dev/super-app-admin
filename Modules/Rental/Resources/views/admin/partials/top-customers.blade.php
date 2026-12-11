@include('partials._dashboard-list-card', [
    'title' => translate('Top customers'),
    'icon' => 'tio-user-big-outlined',
    'tone' => 'violet',
    'round' => true,
    'view_all_url' => route('admin.users.customer.list'),
    'placeholder' => asset('public/assets/admin/img/160x160/img1.jpg'),
    'metric_icon' => 'tio-car',
    'metric_label' => translate('Trips'),
    'rows' => collect($topCustomers)->map(fn ($customer) => [
        'url' => route('admin.users.customer.view', $customer->id),
        'image' => $customer['image_full_url'],
        'name' => $customer->fullName,
        'sub' => $customer->phone,
        'metric' => $customer->trips_count,
    ]),
])
