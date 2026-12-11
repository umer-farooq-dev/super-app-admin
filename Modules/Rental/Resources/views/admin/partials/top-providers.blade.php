@include('partials._dashboard-list-card', [
    'title' => translate('Top providers'),
    'icon' => 'tio-shop-outlined',
    'tone' => 'amber',
    'round' => false,
    'view_all_url' => route('admin.rental.provider.list'),
    'placeholder' => asset('public/assets/admin/img/160x160/img1.jpg'),
    'metric_icon' => 'tio-car',
    'metric_label' => translate('Trips'),
    'rows' => collect($topProviders)->map(fn ($provider) => [
        'url' => route('admin.rental.provider.details', $provider->id),
        'image' => $provider['logo_full_url'],
        'name' => $provider->name,
        'sub' => $provider->phone,
        'metric' => $provider->trips_count,
    ]),
])
