@include('admin-views.report.partials._earning-rank-list', [
    'title' => translate('Zone-wise earnings'),
    'icon' => 'tio-map-outlined',
    'tone' => 'blue',
    'rows' => collect($topZones)->map(fn ($zone) => [
        'name' => $zone['zone_name'],
        'sub' => translate('Total providers') . ': ' . number_format($zone['total_stores']),
        'amount' => $zone['total_earning'],
        'share' => $zone['percentage_of_earning'],
    ]),
])
