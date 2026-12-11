@include('partials._dashboard-list-card', [
    'title' => translate('Top riders'),
    'icon' => 'tio-car',
    'tone' => 'amber',
    'round' => true,
    'view_all_url' => route('admin.users.rider.list'),
    'placeholder' => asset('public/assets/admin/img/admin.png'),
    'metric_icon' => 'tio-route',
    'metric_label' => translate('Rides'),
    'rows' => collect($top_riders)->map(fn ($rider) => [
        'url' => route('admin.users.rider.preview', [$rider['id']]),
        'image' => $rider['image_full_url'],
        'name' => $rider['f_name'],
        'sub' => $rider['phone'],
        'metric' => $rider['driver_trips_count'],
    ]),
])
