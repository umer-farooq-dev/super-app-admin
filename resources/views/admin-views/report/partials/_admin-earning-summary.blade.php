@php
    $net = [
        'value' => $summary['net_profit'],
        'percentage' => $summary['net_profit_percentage'],
        'positive' => $summary['net_profit_positive'],
        'hint' => translate('Net profit is the amount of money a business earns after deducting all expenses from its total earnings'),
    ];
    $cards = [
        [
            'label' => translate('Total earnings'),
            'icon' => 'tio-money-vs',
            'tone' => 'green',
            'value' => $summary['admin_earning'],
            'percentage' => $summary['admin_earning_percentage'],
            'positive' => $summary['admin_earning_positive'],
            'rising_is_good' => true,
        ],
        [
            'label' => translate('Total expenses'),
            'icon' => 'tio-receipt-outlined',
            'tone' => 'red',
            'value' => $summary['admin_expense'],
            'percentage' => $summary['admin_expense_percentage'],
            'positive' => $summary['admin_expense_positive'],
            'rising_is_good' => false,
        ],
    ];
@endphp

@include('admin-views.report.partials._earning-summary-cards', ['net' => $net, 'cards' => $cards])
