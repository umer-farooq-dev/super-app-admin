@include('admin-views.report.partials._earning-rank-list', [
    'title' => translate('Top earning provider'),
    'icon' => 'tio-shop-outlined',
    'tone' => 'amber',
    'placeholder' => asset('public/assets/admin/img/100x100/1.png'),
    'rows' => collect($topProviders)->map(fn ($provider) => [
        'url' => route('admin.store.view', $provider->id),
        'image' => \App\CentralLogics\Helpers::get_full_url('store', $provider->logo, $provider->storage),
        'name' => $provider->provider_name,
        'sub' => $provider->zone_name . ' · ' . translate('Total trips') . ': ' . number_format($provider->total_transactions),
        'amount' => $provider->total_earning,
    ]),
])
