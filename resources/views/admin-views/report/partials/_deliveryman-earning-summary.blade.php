@php
    $net = [
        'value' => $summary['net_profit'] ?? 0,
        'percentage' => $summary['net_profit_percentage'] ?? 0,
        'positive' => $summary['net_profit_positive'] ?? true,
        'hint' => translate('Net profit shows the amount a deliveryman keeps after adding delivery charge and tips, then subtracting the commission paid.'),
    ];
    $cards = [
        [
            'label' => translate('Total earnings with admin commission'),
            'icon' => 'tio-money-vs',
            'tone' => 'green',
            'value' => $summary['total_earnings'] ?? 0,
            'percentage' => $summary['total_earnings_percentage'] ?? 0,
            'positive' => $summary['total_earnings_positive'] ?? true,
            'rising_is_good' => true,
        ],
        [
            'label' => translate('Commission paid'),
            'icon' => 'tio-briefcase-outlined',
            'tone' => 'red',
            'value' => $summary['total_expenses'] ?? 0,
            'percentage' => $summary['total_expenses_percentage'] ?? 0,
            'positive' => $summary['total_expenses_positive'] ?? true,
            'rising_is_good' => false,
        ],
    ];
@endphp

@include('admin-views.report.partials._earning-summary-cards', ['net' => $net, 'cards' => $cards])
