@php
    $net = [
        'value' => $summary['net_profit'] ?? 0,
        'percentage' => $summary['net_profit_percentage'] ?? 0,
        'positive' => $summary['net_profit_positive'] ?? true,
        'hint' => translate('Net profit shows the amount a store keeps after total earnings are reduced by total expenses.'),
    ];
    $cards = [
        [
            'label' => translate('Total earnings with admin commission'),
            'icon' => 'tio-money-vs',
            'tone' => 'green',
            'value' => $summary['total_earnings_with_admin_commission'] ?? $summary['total_earnings'] ?? 0,
            'percentage' => $summary['total_earnings_percentage'] ?? 0,
            'positive' => $summary['total_earnings_positive'] ?? true,
            'rising_is_good' => true,
        ],
        [
            'label' => translate('Total expenses'),
            'icon' => 'tio-receipt-outlined',
            'tone' => 'red',
            'value' => $summary['total_expenses'] ?? 0,
            'percentage' => $summary['total_expenses_percentage'] ?? 0,
            'positive' => $summary['total_expenses_positive'] ?? true,
            'rising_is_good' => false,
        ],
    ];
@endphp

@include('admin-views.report.partials._earning-summary-cards', ['net' => $net, 'cards' => $cards])
