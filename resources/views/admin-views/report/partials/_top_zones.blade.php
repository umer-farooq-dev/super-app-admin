@include('admin-views.report.partials._earning-rank-list', [
    'title' => translate('Zone-wise earnings'),
    'icon' => 'tio-map-outlined',
    'tone' => 'blue',
    'rows' => $topZones->map(fn ($zone) => [
        'name' => $zone['zone_name'],
        'sub' => isset($zone['total_order_count'])
            ? translate('Total orders') . ': ' . number_format($zone['total_order_count'])
            : translate('Total stores') . ': ' . number_format($zone['total_stores']),
        'amount' => $zone['total_earning'],
        'share' => $zone['percentage_of_earning'],
    ]),
])
